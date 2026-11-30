<?php
require_once dirname(__DIR__) . '/include/statistics.php';
function checkStats($actual, $expected, $name) {
    if ($actual !== $expected) {
        fwrite(STDERR, $name . ': ' . var_export($actual, true) . "\n");
        exit(1);
    }
}
checkStats(DLM_statsDate('2024-02-29', 'fallback'), '2024-02-29', 'Leap date');
checkStats(DLM_statsDate('2026-02-29', 'fallback'), 'fallback', 'Invalid date');
checkStats(DLM_statsDate(array(), 'fallback'), 'fallback', 'Non-string date');
checkStats(DLM_statsRange(array('from'=>'2026-11-01','to'=>'2026-11-30'),'2026-11-30'),
    array('2026-11-01','2026-11-30','2026-10-02','2026-10-31'), 'Equivalent preceding period');
checkStats(DLM_statsRange(array('from'=>'2026-11-30','to'=>'2026-12-01'),'2026-11-30'),
    array('2026-11-30','2026-11-30','2026-11-29','2026-11-29'), 'Future range clamped');
checkStats(DLM_statsBucket('week'), 'DATE_SUB(s.stat_date, INTERVAL WEEKDAY(s.stat_date) DAY)', 'Monday week');
checkStats(DLM_statsBucket('injection'), 's.stat_date', 'Bucket whitelist');
checkStats(DLM_statsCsvCell('=1+1'), "'=1+1", 'CSV formula protection');
checkStats(DLM_statsCsvCell('  @SUM(A1)'), "'  @SUM(A1)", 'Whitespace formula protection');
checkStats(DLM_statsCsvCell('Menu 1.5.0'), 'Menu 1.5.0', 'Ordinary CSV cell');
checkStats(DLM_statsFillSeries(array(array('bucket'=>'2026-11-02','hits'=>'7')), '2026-11-01','2026-11-03','day'),
    array(array('bucket'=>'2026-11-01','hits'=>0),array('bucket'=>'2026-11-02','hits'=>'7'),array('bucket'=>'2026-11-03','hits'=>0)), 'Zero days');
checkStats(DLM_statsFillSeries(array(), '2026-11-02','2026-11-01','day'), array(), 'Before tracking');
echo "Statistics helper checks passed\n";
