<?php
// Daily download aggregation and Root-only reports. PHP 5.6 compatible.

function DLM_statsRecord($lid)
{
    global $_TABLES;
    $id = DB_escapeString($lid);
    $day = date('Y-m-d');
    // Atomic increment: concurrent requests cannot overwrite one another.
    if (!DB_query("INSERT INTO {$_TABLES['downloadstatsdaily']} (lid,stat_date,hits)
        VALUES ('$id','$day',1) ON DUPLICATE KEY UPDATE hits=hits+1", 1)) {
        DLM_errorLog('Downloads: daily statistics increment failed.');
    }
}

function DLM_statsDate($value, $default)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return $default;
    }
    $parts = explode('-', $value);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]) ? $value : $default;
}

function DLM_statsRange($request, $today)
{
    $end = new DateTimeImmutable($today);
    $from = DLM_statsDate(isset($request['from']) ? $request['from'] : null, $end->modify('-29 days')->format('Y-m-d'));
    $to = DLM_statsDate(isset($request['to']) ? $request['to'] : null, $today);
    $to = min($to, $today);
    $to = max($to, '1900-01-01');
    $from = max('1900-01-01', min($from, $to));
    $last = new DateTimeImmutable($to);
    $from = max($from, $last->modify('-3659 days')->format('Y-m-d'));
    $first = new DateTimeImmutable($from);
    $days = (int)$first->diff($last)->format('%a') + 1;
    return array($from, $to, $first->modify('-' . $days . ' days')->format('Y-m-d'),
        $first->modify('-1 day')->format('Y-m-d'));
}

function DLM_statsBucket($period)
{
    $expressions = array(
        'day' => 's.stat_date',
        'week' => 'DATE_SUB(s.stat_date, INTERVAL WEEKDAY(s.stat_date) DAY)',
        'month' => "DATE_FORMAT(s.stat_date,'%Y-%m-01')",
        'year' => "DATE_FORMAT(s.stat_date,'%Y-01-01')"
    );
    return isset($expressions[$period]) ? $expressions[$period] : $expressions['day'];
}

function DLM_statsFillSeries($rows, $from, $to, $period)
{
    if ($from > $to) return array();
    $counts = array();
    foreach ($rows as $row) $counts[$row['bucket']] = $row['hits'];
    $cursor = new DateTimeImmutable($from);
    $end = new DateTimeImmutable($to);
    $step = '+1 day';
    if ($period === 'week') {
        $cursor = $cursor->modify('monday this week');
        $step = '+1 week';
    } elseif ($period === 'month') {
        $cursor = $cursor->modify('first day of this month');
        $step = '+1 month';
    } elseif ($period === 'year') {
        $cursor = new DateTimeImmutable($cursor->format('Y-01-01'));
        $step = '+1 year';
    }
    $result = array();
    while ($cursor <= $end) {
        $key = $cursor->format('Y-m-d');
        $result[] = array('bucket'=>$key, 'hits'=>isset($counts[$key]) ? $counts[$key] : 0);
        $cursor = $cursor->modify($step);
    }
    return $result;
}

function DLM_statsCsvCell($value)
{
    $value = (string)$value;
    // Prevent spreadsheet formula execution, including leading whitespace.
    return preg_match('/^[\s\x00-\x1f]*[=+@-]/', $value) ? "'" . $value : $value;
}

function DLM_statsRows($sql)
{
    $result = DB_query($sql, 1);
    if (!$result) {
        DLM_errorLog('Downloads: statistics report query failed.');
        return false;
    }
    $rows = array();
    while ($row = DB_fetchArray($result)) {
        $rows[] = $row;
    }
    return $rows;
}

function DLM_statsReport($request)
{
    global $_TABLES, $_CONF;
    if (!SEC_inGroup('Root') || !SEC_hasRights('downloads.edit')) {
        return '';
    }
    $escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
    $today = date('Y-m-d');
    list($from, $to, $previousFrom, $previousTo) = DLM_statsRange($request, $today);
    $period = isset($request['period']) && is_string($request['period']) &&
        in_array($request['period'], array('day','week','month','year'), true) ? $request['period'] : 'day';
    $cid = isset($request['category']) && is_string($request['category']) ? $request['category'] : '';
    $lid = isset($request['file']) && is_string($request['file']) ? $request['file'] : '';
    $filter = ($cid !== '' ? " AND d.cid='" . DB_escapeString($cid) . "'" : '') .
        ($lid !== '' ? " AND d.lid='" . DB_escapeString($lid) . "'" : '');
    $join = " FROM {$_TABLES['downloadstatsdaily']} s JOIN {$_TABLES['downloads']} d ON s.lid=d.lid";
    $where = " WHERE s.stat_date BETWEEN '$from' AND '$to'" . $filter;
    $previousWhere = " WHERE s.stat_date BETWEEN '$previousFrom' AND '$previousTo'" . $filter;
    $bucket = DLM_statsBucket($period);
    $meta = DLM_statsRows("SELECT tracking_started FROM {$_TABLES['downloadstatsmeta']} WHERE id=1");
    $current = DLM_statsRows("SELECT COALESCE(SUM(s.hits),0) AS total" . $join . $where);
    $previous = DLM_statsRows("SELECT COALESCE(SUM(s.hits),0) AS total" . $join . $previousWhere);
    $series = DLM_statsRows("SELECT $bucket AS bucket,SUM(s.hits) AS hits" . $join . $where . " GROUP BY bucket ORDER BY bucket");
    $top = DLM_statsRows("SELECT d.lid,d.title,d.project,SUM(s.hits) AS hits" . $join . $where .
        " GROUP BY d.lid,d.title,d.project ORDER BY hits DESC,d.lid LIMIT 100");
    $projects = DLM_statsRows("SELECT d.project AS name,SUM(s.hits) AS hits" . $join . $where .
        " AND d.project<>'' GROUP BY d.project ORDER BY hits DESC,d.project LIMIT 100");
    $categoryRanks = DLM_statsRows("SELECT d.cid AS id,c.title AS name,SUM(s.hits) AS hits" . $join .
        " LEFT JOIN {$_TABLES['downloadcategories']} c ON c.cid=d.cid" . $where .
        " GROUP BY d.cid,c.title ORDER BY hits DESC,d.cid LIMIT 100");
    $categories = DLM_statsRows("SELECT cid,title FROM {$_TABLES['downloadcategories']} ORDER BY title");
    $files = DLM_statsRows("SELECT lid,title FROM {$_TABLES['downloads']} ORDER BY title");
    if (!$meta || !$current || !$previous || $series === false || $top === false ||
        $categories === false || $files === false || $projects === false || $categoryRanks === false) {
        return '<p>Statistics are unavailable. Check the plugin database upgrade and error log.</p>';
    }
    $start = $meta[0]['tracking_started'];
    $series = DLM_statsFillSeries($series, max($from, $start), $to, $period);
    $total = (int)$current[0]['total'];
    $prior = (int)$previous[0]['total'];
    $complete = $previousFrom > $start && $from > $start && $to < $today;
    $priorLabel = $previousFrom <= $start ? 'N/A (incomplete coverage)' : (string)$prior;
    $delta = $complete && $prior > 0 ? round(($total-$prior)*100/$prior, 1) . '%' : 'N/A';
    if (isset($request['export']) && $request['export'] === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="downloads-statistics.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('Tracking started', $start));
        fputcsv($out, array('Selected range', $from, $to, $total));
        fputcsv($out, array('Previous range', $previousFrom, $previousTo, $priorLabel, $delta));
        fputcsv($out, array('Period starting', 'Downloads'));
        foreach ($series as $row) fputcsv($out, array($row['bucket'], $row['hits']));
        fputcsv($out, array('Top file ID', 'Title', 'Project', 'Downloads'));
        foreach ($top as $row) fputcsv($out, array(DLM_statsCsvCell($row['lid']), DLM_statsCsvCell($row['title']), DLM_statsCsvCell($row['project']), $row['hits']));
        foreach (array('Top projects' => $projects, 'Top categories' => $categoryRanks) as $label => $ranking) {
            fputcsv($out, array($label, 'Downloads'));
            foreach ($ranking as $row) fputcsv($out, array(DLM_statsCsvCell($row['name']), $row['hits']));
        }
        fclose($out);
        exit;
    }
    $html = '<h2>Download statistics</h2><p>Tracking began on ' . $escape($start) .
        '. Earlier period counts are unavailable; today and the first tracking day may be incomplete. Deleted files are excluded.</p>';
    $html .= '<form method="get" action="' . $escape($_CONF['site_admin_url'] . '/plugins/downloads/index.php') .
        '"><input type="hidden" name="op" value="statistics">' .
        '<label>From <input type="date" name="from" value="' . $escape($from) . '"></label> ' .
        '<label>To <input type="date" name="to" value="' . $escape($to) . '"></label> ' .
        '<label>Group by <select name="period">';
    foreach (array('day','week','month','year') as $p) {
        $html .= '<option value="' . $p . '"' . ($period === $p ? ' selected' : '') . '>' . ucfirst($p) . '</option>';
    }
    $html .= '</select></label> <label>Category <select name="category"><option value="">All</option>';
    foreach ($categories as $row) {
        $html .= '<option value="' . $escape($row['cid']) . '"' . ($cid === $row['cid'] ? ' selected' : '') . '>' . $escape($row['title']) . '</option>';
    }
    $html .= '</select></label> <label>File <select name="file"><option value="">All</option>';
    foreach ($files as $row) {
        $html .= '<option value="' . $escape($row['lid']) . '"' . ($lid === $row['lid'] ? ' selected' : '') . '>' . $escape($row['title']) . '</option>';
    }
    $html .= '</select></label> <button type="submit">Apply</button> <button type="submit" name="export" value="csv">Export CSV</button></form>';
    $html .= '<p><strong>' . $total . '</strong> downloads; previous equivalent period (' . $previousFrom . ' to ' . $previousTo . '): ' . $priorLabel . '; change: ' . $delta . '.</p>';
    $html .= '<h3>Downloads by period</h3><table class="admin-list-table"><thead><tr><th>Period starting</th><th>Downloads</th></tr></thead><tbody>';
    foreach ($series as $row) $html .= '<tr><td>' . $escape($row['bucket']) . '</td><td>' . $escape($row['hits']) . '</td></tr>';
    $html .= '</tbody></table><h3>Top downloads (up to 100)</h3><table class="admin-list-table"><thead><tr><th>File</th><th>Project</th><th>Downloads</th></tr></thead><tbody>';
    foreach ($top as $row) $html .= '<tr><td>' . $escape($row['title']) . '</td><td>' . $escape($row['project']) . '</td><td>' . $escape($row['hits']) . '</td></tr>';
    $html .= '</tbody></table>';
    foreach (array('Top projects' => $projects, 'Top categories' => $categoryRanks) as $label => $ranking) {
        $html .= '<h3>' . $label . '</h3><table class="admin-list-table"><thead><tr><th>Name</th><th>Downloads</th></tr></thead><tbody>';
        foreach ($ranking as $row) $html .= '<tr><td>' . $escape($row['name']) . '</td><td>' . $escape($row['hits']) . '</td></tr>';
        $html .= '</tbody></table>';
    }
    return $html;
}
