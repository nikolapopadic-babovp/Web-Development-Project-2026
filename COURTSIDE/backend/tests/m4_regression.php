<?php
/** CLI only. Run against a disposable copy of the original seed database. */
// Restrict this diagnostic to the command line to avoid web-triggered test runs.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../vendor/autoload.php';

$total = 0;
// Stop on a failed invariant before reporting a successful total.
function expectResult(bool $ok, string $label): void
{
    global $total;
    if (!$ok) throw new RuntimeException("Failed: $label");
    ++$total;
    echo "PASS  $label\n";
}

// Verify both that an operation fails and that its domain status matches the intended rule.
function expectRejection(int $status, callable $action, string $label): void
{
    try {
        $action();
    } catch (ServiceException $error) {
        expectResult($error->status() === $status, $label);
        return;
    }
    expectResult(false, $label);
}

$db = Database::connect();
// The shared PDO handle lets the outer test roll back all nested service writes.
$db->beginTransaction();
try {
    $users = new UserService();
    $courts = new CourtService();
    $runs = new RunService();
    $members = new RunMemberService();
    $admins = array_filter($users->getAll(), fn($row) => $row['role'] === 'admin');
    if (count($admins) !== 1 || $users->getById(1)['role'] !== 'admin') {
        throw new RuntimeException('This test expects the unmodified sample accounts.');
    }
    expectRejection(409, fn() => $users->update(1, ['role'=>'player']), 'Cannot demote sole admin');
    expectRejection(409, fn() => $users->delete(1), 'Cannot delete sole admin');
    expectRejection(400, fn() => $users->update(2, ['role'=>'other']), 'Invalid role');
    $users->update(2, ['role'=>'admin']);
    expectResult($users->update(1, ['role'=>'player'])['role'] === 'player', 'Second administrator permits reassignment');
    expectResult(Validation::length(str_repeat('Ć', 100)) === 100, 'Character counting without byte truncation');
    $court = $courts->create(['name'=>'Court 0','city'=>'Tuzla','is_indoor'=>true,'latitude'=>0,'longitude'=>0]);
    expectResult($court['is_indoor'] === true && $court['latitude'] === 0.0, 'Boolean and numeric court response');
    $matches = $courts->search(['q'=>'0']);
    expectResult(count($matches) === 1 && $matches[0]['court_id'] === $court['court_id'], 'Literal zero filter');
    $game = $runs->create(['court_id'=>$court['court_id'],'creator_user_id'=>2,'title'=>'Regression',
        'starts_at'=>gmdate('Y-m-d H:i:s', time()+86400),'max_players'=>2]);
    $id = (int) $game['run_id'];
    $first = $members->create(['run_id'=>$id,'user_id'=>2]);
    $members->create(['run_id'=>$id,'user_id'=>3]);
    expectResult($runs->getById($id)['status'] === 'full', 'Final place makes game full');
    expectRejection(409, fn() => $members->create(['run_id'=>$id,'user_id'=>4]), 'Extra join blocked');
    $waiting = $members->create(['run_id'=>$id,'user_id'=>4,'membership_status'=>'waitlisted']);
    expectResult($runs->getById($id)['joined_count'] === 2, 'Waitlist consumes no place');
    expectRejection(409, fn() => $members->update($waiting['run_member_id'], ['membership_status'=>'joined']), 'Full game blocks promotion');
    $members->delete($first['run_member_id']);
    expectResult($runs->getById($id)['status'] === 'open', 'Leaving frees a place');
    $members->update($waiting['run_member_id'], ['membership_status'=>'joined']);
    expectResult($runs->getById($id)['status'] === 'full', 'Waitlisted player can take freed place');
    expectResult($runs->update($id, ['max_players'=>3])['status'] === 'open', 'Capacity increase reopens game');
    $members->create(['run_id'=>$id,'user_id'=>5]);
    expectRejection(409, fn() => $runs->update($id, ['max_players'=>2]), 'Cannot reduce capacity below attendance');
    $runs->update($id, ['status'=>'completed','starts_at'=>gmdate('Y-m-d H:i:s', time()-86400)]);
    expectRejection(400, fn() => $runs->update($id, ['status'=>'open']), 'Reopening requires future start');
    expectRejection(400, fn() => Validation::utcDate('0000-01-01T00:00:00Z'), 'Year zero is not a valid database datetime');
    expectRejection(400, fn() => Validation::utcDate('9999-12-31T23:59:59-01:00'), 'Timezone conversion cannot exceed database range');
    expectResult(Validation::utcDate('2032-07-14T20:30:00+02:00') === '2032-07-14 18:30:00', 'Convert offset datetime to UTC');
    $own = $members->forPlayer(2, 100, 0);
    expectResult($own !== [] && count(array_filter($own, fn($m) => (int) $m['user_id'] !== 2)) === 0, 'Private memberships');
} finally {
    $db->rollBack();
}
echo "$total checks passed. Test rows rolled back.\n";
