<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/catalog.php';
require dirname(__DIR__) . '/src/listing.php';
if (PHP_SAPI !== 'cli') exit(1);

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$path = tempnam(sys_get_temp_dir(), 'stepcrm-test-');
if ($path === false) throw new RuntimeException('Unable to create temporary test file.');
putenv('CRM_DB_PATH=' . $path);
try {
    $db = db(true);
    $db->exec(file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $c = catalog();
    $hash = password_hash('test-only-unique-example', PASSWORD_DEFAULT);
    query($db, 'INSERT INTO users(username,password_hash) VALUES(?,?)', ['test-admin', $hash]);
    check(password_verify('test-only-unique-example', $hash), 'Password hashing failed');
    $_POST = ['company_name'=>'Example Employer','company_email'=>'contact@example.com','industry'=>'Example'];
    saveRecord($db, 'employers', $c['employers'], 0);
    $_POST = ['candidate_name'=>'Example Candidate','lead_status'=>'new','email'=>'candidate@example.com'];
    saveRecord($db, 'leads', $c['leads'], 0);
    $_POST = ['employer_id'=>'1','requirement_title'=>'Example Role','total_vacancies'=>'2','status'=>'open'];
    saveRecord($db, 'requirements', $c['requirements'], 0);
    $_POST = ['lead_id'=>'1','employer_id'=>'','followup_type'=>'call','scheduled_at'=>'2030-01-01T09:00','status'=>'pending'];
    saveRecord($db, 'follow_ups', $c['follow_ups'], 0);
    check((int)$db->query('SELECT COUNT(*) FROM follow_ups')->fetchColumn()===1, 'Create failed');
    $_POST['status']='completed';
    saveRecord($db, 'follow_ups', $c['follow_ups'], 1);
    check($db->query('SELECT completed_at FROM follow_ups WHERE id=1')->fetchColumn() !== null, 'Completion timestamp missing');
    $_POST['status']='pending';
    saveRecord($db, 'follow_ups', $c['follow_ups'], 1);
    check($db->query('SELECT completed_at FROM follow_ups WHERE id=1')->fetchColumn() === null, 'Rescheduling failed');
    $_POST['employer_id']='1';
    try { normalizeRecord($db, 'follow_ups', $c['follow_ups']); throw new RuntimeException('Accepted two targets'); }
    catch (InvalidArgumentException $e) {}
    $_POST = ['candidate_name'=>'Example Candidate','lead_status'=>'bad'];
    try { normalizeRecord($db, 'leads', $c['leads']); throw new RuntimeException('Accepted invalid status'); }
    catch (InvalidArgumentException $e) {}
    try { query($db, 'DELETE FROM employers WHERE id=1'); throw new RuntimeException('Deleted referenced employer'); }
    catch (PDOException $e) {}
    // Search by related employer, literal wildcard handling and status filter.
    check(listCount($db, 'requirements', ['q'=>'example employer','status'=>'open'])===1, 'Related employer search failed');
    check(listCount($db, 'requirements', ['status'=>'filled'])===0, 'Status filtering failed');
    check(listCount($db, 'requirements', ['q'=>'%'])===0, 'Search wildcard was not literal');
    check(listCount($db, 'requirements', ['q'=>"' OR 1=1 --"])===0, 'Unsafe search');
    check(listCount($db, 'follow_ups', ['q'=>'Example Candidate'])===1, 'Related candidate search failed');
    $clock = new DateTimeImmutable('2030-01-01 10:00:00', crmTimeZone());
    check(listCount($db, 'follow_ups', ['due'=>'due'], $clock)===1, 'Due filter failed');
    $clock = new DateTimeImmutable('2029-12-31 10:00:00', crmTimeZone());
    check(listCount($db, 'follow_ups', ['due'=>'upcoming'], $clock)===1, 'Upcoming filter failed');
    check(completePendingFollowup($db, 1), 'Quick completion failed');
    check(!completePendingFollowup($db, 1), 'Quick completion is not idempotent');
    check(listCount($db, 'follow_ups', ['due'=>'upcoming'], $clock)===0, 'Completed item still in upcoming');
    check(recordValue(listRecords($db,'requirements',[])[0],$c['requirements'],'employer_id')==='Example Employer', 'Relation display failed');
    check(safeCsvCell(' =2+2') === "' =2+2", 'Formula injection guard failed');
    check(safeCsvCell('Safe text') === 'Safe text', 'Ordinary CSV value changed');
    $stream = fopen('php://temp','w+');
    writeListCsv($stream, $c['requirements'], listRecords($db,'requirements',[]));
    rewind($stream);
    check(fgetcsv($stream, 0, ',', '"', '')[0] === 'Job title', 'CSV header invalid');
    check(fgetcsv($stream, 0, ',', '"', '')[1] === 'Example Employer', 'CSV relation invalid');
    fclose($stream);
    // Pagination returns stable, non-overlapping pages.
    for ($i=0; $i<52; $i++) {
        query($db, 'INSERT INTO employers(company_name) VALUES(?)', ['Synthetic ' . $i]);
    }
    $first = listRecords($db,'employers',[],50);
    $second = listRecords($db,'employers',[],50,50);
    check(count($first)===50 && count($second)===3, 'Pagination size failed');
    check(!array_intersect(array_column($first,'id'),array_column($second,'id')), 'Pagination overlap');
    query($db, 'DELETE FROM follow_ups WHERE id=1');
    query($db, 'DELETE FROM leads WHERE id=1');
    check((int)$db->query('SELECT COUNT(*) FROM leads')->fetchColumn()===0, 'Delete failed');
    $unsafePath = dirname(__DIR__) . '/public/unsafe-test.sqlite';
    putenv('CRM_DB_PATH=' . $unsafePath);
    try {
        db(true);
        throw new RuntimeException('Database permitted in public directory');
    } catch (RuntimeException $ex) {
        check($ex->getMessage() === 'The database must be outside the public directory.', 'Unexpected public-path result');
    } finally {
        putenv('CRM_DB_PATH=' . $path);
    }
    check(!file_exists($unsafePath), 'Public database unexpectedly created');
    check(e('<script>') === '&lt;script&gt;', 'Escaping failed');
    echo "All smoke tests passed.\n";
} finally {
    unset($db);
    putenv('CRM_DB_PATH');
    @unlink($path);
}
