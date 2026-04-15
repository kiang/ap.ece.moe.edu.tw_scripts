<?php
/**
 * 01_punish_daily.php
 *
 * Scrapes the MOE preschool punishment search portal (punishSearch.aspx) for
 * every city/county and writes one JSON file per school under:
 *   <dataRepo>/docs/data/punish/<city>/<schoolName>.json
 *
 * Each JSON file contains an array of punishment records sorted by date.
 * Running this script daily accumulates new records without duplicating existing ones.
 *
 * Record format (index → field):
 *   0 date        處分日期
 *   1 case#       案號
 *   2 law         違反法規
 *   3 violation   違規事項
 *   4 person      受處分人
 *   5 penalty     處分內容
 *   6 school_name 幼兒園名稱  (moved to index 6 for backward compatibility)
 */

require __DIR__ . '/config.php';

use Goutte\Client;
use Symfony\Component\HttpClient\HttpClient;

// SSL verification is disabled because ap.ece.moe.edu.tw uses a certificate
// that fails local CA verification. See CLAUDE.md for details.
$client = new Client(HttpClient::create(['verify_peer' => false, 'verify_host' => false]));
$client->setServerParameter('HTTP_USER_AGENT', 'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:73.0) Gecko/20100101 Firefox/73.0');

// MOE city/county codes used as the ddlCityS dropdown value in the search form.
// Keys are the two-digit codes the portal expects; values are display names used
// as directory names in the data repo.
$cities = [
    '02' => '臺北市',
    '01' => '基隆市',
    '03' => '新北市',
    '05' => '桃園市',
    '06' => '新竹市',
    '07' => '新竹縣',
    '08' => '苗栗縣',
    '09' => '臺中市',
    '11' => '彰化縣',
    '12' => '南投縣',
    '13' => '雲林縣',
    '14' => '嘉義市',
    '15' => '嘉義縣',
    '16' => '臺南市',
    '18' => '高雄市',
    '20' => '屏東縣',
    '21' => '臺東縣',
    '22' => '花蓮縣',
    '04' => '宜蘭縣',
    '23' => '澎湖縣',
    '24' => '金門縣',
    '25' => '連江縣',
];

/**
 * Fetch and parse punishment records from a school's detail page.
 *
 * The detail page (punish_view.aspx) contains a table inside #mainPanel.
 * Each data row has exactly 8 <td> elements. The raw column order from the
 * table is: date, school_name, case#, law, violation, person, penalty —
 * but we reorder to put school_name last (index 6) to match the format that
 * was established before school_name was added to the record.
 *
 * @param Client $client    Goutte client (shared, already authenticated/cookied).
 * @param string $detailUrl Full URL to the punish_view.aspx detail page.
 * @return array<int, array> Array of records; each record is a 7-element array.
 */
function fetchPunishmentRecords(Client $client, string $detailUrl): array
{
    $client->request('GET', $detailUrl);
    // &nbsp; in the HTML would survive strip_tags as a literal space; strip it
    // here so text comparisons and trimming work cleanly.
    $page = str_replace('&nbsp;', '', $client->getResponse()->getContent());

    // The punishment table lives between #mainPanel and the Exit button.
    $start = strpos($page, '<div id="mainPanel">');
    $end   = strpos($page, '<input type="submit" name="btnExit"', $start);
    $rows  = explode('</tr>', substr($page, $start, $end - $start));

    $records = [];
    foreach ($rows as $row) {
        $cols = explode('</td>', $row);
        // Data rows have exactly 8 cells (7 columns + trailing empty split item).
        if (count($cols) !== 8) {
            continue;
        }
        foreach ($cols as $k => $v) {
            $cols[$k] = trim(strip_tags($v));
        }
        array_pop($cols); // remove trailing empty element from the split

        // Reorder: date, case#, law, violation, person, penalty, school_name
        // Raw table order is cols[0..6]: date, school_name, case#, law, violation, person, penalty
        $records[] = [$cols[0], $cols[2], $cols[3], $cols[4], $cols[5], $cols[6], $cols[1]];
    }
    return $records;
}

/**
 * Parse a single result card from the search results listing.
 *
 * Each card is a <div class="kdCard-txt"> block. It contains a JavaScript
 * call with the relative detail URL embedded between single-quotes (encoded
 * as &#39;), and the school name as plain text on the second non-empty line.
 *
 * @param string $block Raw HTML of one card block (from kdCard-txt to </td>).
 * @return array{url: string, schoolName: string}
 */
function parseCardBlock(string $block): array
{
    // The detail URL is embedded in a JS onclick like: '/dtl/punish_view.aspx?...'
    // &#39; is the HTML-encoded single-quote that closes the string literal.
    $urlPos    = strpos($block, '/dtl/punish_view.aspx');
    $urlPosEnd = strpos($block, '&#39;', $urlPos);
    $url       = 'https://ap.ece.moe.edu.tw/webecems' . substr($block, $urlPos, $urlPosEnd - $urlPos);

    // Strip all tags, collapse whitespace runs to newlines, then the school
    // name appears on the second line (index 1).
    $text       = str_replace('&nbsp;', ' ', strip_tags($block));
    $lines      = explode("\n", preg_replace('/[ \n\r]+/', "\n", $text));
    $schoolName = $lines[1];

    return ['url' => $url, 'schoolName' => $schoolName];
}

/**
 * Merge new records into a school's existing JSON file, then save.
 *
 * Deduplication key is case# (index 1) + violation (index 3) + person (index 4).
 * All three fields are needed: the same case number and violation text can appear
 * on multiple rows when several individuals are penalised under the same ruling
 * (e.g. the responsible person and an employee each receive separate penalties).
 * Records are sorted ascending by date (index 0) before writing.
 *
 * @param string  $filePath   Absolute path to the school's .json file.
 * @param array[] $newRecords Records returned by fetchPunishmentRecords().
 */
function mergeAndSave(string $filePath, array $newRecords): void
{
    if (file_exists($filePath)) {
        $existing = json_decode(file_get_contents($filePath), true);
    } else {
        $existing = [];
    }

    // Build a lookup of already-stored records so we can skip duplicates.
    $seen = [];
    foreach ($existing as $record) {
        $seen[$record[1] . $record[3] . $record[4]] = true;
    }

    foreach ($newRecords as $record) {
        $key = $record[1] . $record[3] . $record[4];
        if (!isset($seen[$key])) {
            $existing[]  = $record;
            $seen[$key]  = true;
        }
    }

    usort($existing, fn($a, $b) => $a[0] <=> $b[0]);
    file_put_contents($filePath, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * Process all result cards on a single search-results page.
 *
 * Iterates over every kdCard-txt block in $pageContent, fetches the
 * corresponding detail page, and merges the records into the school's file.
 *
 * @param Client $client      Shared Goutte client.
 * @param string $pageContent Raw HTML of one search-results page.
 * @param string $dataPath    Directory where per-school JSON files are stored.
 */
function processPage(Client $client, string $pageContent, string $dataPath): void
{
    $pos = strpos($pageContent, '<div class="kdCard-txt">');
    while ($pos !== false) {
        $nextPos = strpos($pageContent, '</td>', $pos + 1);
        $block   = substr($pageContent, $pos, $nextPos - $pos);

        $card    = parseCardBlock($block);
        $records = fetchPunishmentRecords($client, $card['url']);
        mergeAndSave($dataPath . '/' . $card['schoolName'] . '.json', $records);

        // Advance to the next card, starting the search after the current block.
        $pos = strpos($pageContent, '<div class="kdCard-txt">', $nextPos);
    }
}

// --- Main loop ---
// Land on the search form, then iterate over every city/county.
$crawler = $client->request('GET', 'https://ap.ece.moe.edu.tw/webecems/punishSearch.aspx');

foreach ($cities as $code => $city) {
    $dataPath = $dataRepo . '/docs/data/punish/' . $city;
    if (!file_exists($dataPath)) {
        mkdir($dataPath, 0777, true);
    }

    // Submit the city filter and process the first page of results.
    $form    = $crawler->selectButton('搜尋')->form();
    $crawler = $client->submit($form, ['ddlCityS' => $code]);
    $pageContent = $client->getResponse()->getContent();

    processPage($client, $pageContent, $dataPath);

    // The pager uses ASP.NET postback; click "next page" until it disappears.
    while (strpos($pageContent, 'PageControl1$lbNextPage') !== false) {
        $form    = $crawler->filter('#form1')->form();
        $crawler = $client->submit($form, ['__EVENTTARGET' => 'PageControl1$lbNextPage']);
        $pageContent = $client->getResponse()->getContent();

        processPage($client, $pageContent, $dataPath);
    }
}
