<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Rules.php';
require dirname(__DIR__) . '/src/Catalog.php';
require dirname(__DIR__) . '/src/Tbo.php';
require dirname(__DIR__) . '/src/Db.php';
require dirname(__DIR__) . '/src/Flow.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL $label\n");
        exit(1);
    }
    echo "ok $label\n";
}

$parsed = Rules::parseServiceCase(' s-12345 ');
check($parsed['ok'] && $parsed['value'] === 'S-12345', 'service case');
check(Rules::parseServiceCase('S-1234')['ok'] === false, 'short service case');
check(Rules::parseEmail('MISSING EMAIL')['value'] === 'MISSING EMAIL', 'missing email');
check(Rules::parseEmail('not-an-email')['ok'] === false, 'bad email');
check(Rules::formatMobile('+32476123456')['ok'] === true, 'mobile');
check(Rules::parseLandline('+3211234567')['ok'] === true, 'landline');
check(Rules::parseBelgianAccount('BE68 5390 0754 7034')['ok'] === true, 'iban');
check(Rules::parseBelgianAccount('BE00 0000 0000 0000')['ok'] === false, 'bad iban');
$mac = Rules::formatMac('A2B2C3D4E5F6');
check($mac['ok'] && $mac['value'] === 'A2:B2:C3:D4:E5:F6', 'mac');
$move = Rules::buildMove(['oldAddress' => 'Oude straat 1 Mol', 'newAddress' => 'Nieuwe straat 2 Mol', 'scope' => 'mobile', 'mobiles' => ['+32476123456'], 'install' => 'comfort']);
check($move['ok'] && str_contains($move['value'], 'Selfstarter') && !str_contains($move['value'], 'MAC'), 'mobile move');
$open = ['route' => 'tbo', 'phase' => 'waiting', 'step' => 0, 'lastKind' => null, 'closeReady' => false];
check(Rules::canClose($open)['ok'] === false, 'waiting tbo cannot close');
check(Rules::canClose(['route' => 'internal', 'phase' => 'waiting', 'step' => 0, 'lastKind' => null, 'closeReady' => false])['ok'] === false, 'waiting bo cannot close');
check(Rules::applyContact($open, 'voicemail')['ok'] === false, 'no voicemail while waiting tbo');
$resolved = ['route' => 'tbo', 'phase' => 'resolved', 'step' => 0, 'lastKind' => null, 'closeReady' => false];
$voice = Rules::applyContact($resolved, 'voicemail');
check($voice['ok'] && $voice['value']['step'] === 1 && Rules::canClose($voice['value'])['ok'] === false, 'voicemail is one attempt');
$reached = Rules::applyContact($resolved, 'contacted');
check($reached['ok'] && Rules::canClose($reached['value'])['ok'] === true, 'reached can close');
check(Rules::followupBlocks([2, 1]) === true && Rules::followupBlocks([2, 2]) === false, 'two attempts');
check(Rules::cardBorder('My Work', 1) === 'blue' && Rules::cardBorder('My Work', 2) === 'orange' && Rules::cardBorder('My Work', 5) === 'red', 'work border');
check(Rules::cardBorder('My Urgent Work', 0) === 'blue' && Rules::cardBorder('My Urgent Work', 1) === 'orange' && Rules::cardBorder('My Urgent Work', 4) === 'red', 'urgent border');
check(Rules::cardBorder('Closed Cases', 9) === 'blue', 'closed border');
check(Rules::shopClosed('employee', new DateTimeImmutable('2026-06-15 19:05:00+02:00')) === true, 'shop closed');
check(Rules::shopClosed('manager', new DateTimeImmutable('2026-06-15 19:05:00+02:00')) === false, 'manager exempt');
check(Rules::shopClosed('employee', new DateTimeImmutable('2026-06-15 18:30:00+02:00'), '18:30') === true, 'custom close');
check(Rules::shopClosed('employee', new DateTimeImmutable('2026-06-15 18:29:00+02:00'), '18:30') === false, 'before custom close');
$pills = Rules::pills(['route' => 'internal', 'phase' => 'resolved', 'escalated_48' => 1, 'escalated_72' => 0], 'backoffice');
check($pills[0][0] === 'Follow-up by Employee' && $pills[0][1] === 'tbo', 'orange backoffice follow-up');
$red = Rules::pills(['route' => 'internal', 'phase' => 'resolved', 'escalated_48' => 1, 'escalated_72' => 1], 'backoffice');
check($red[0][1] === 'hot', 'red backoffice follow-up');

putenv('CF_NOW=2026-06-15 10:00:00+02:00');
$dir = sys_get_temp_dir() . '/caseflow-php-' . getmypid();
@mkdir($dir, 0775, true);
$db = new Db(['driver' => 'sqlite', 'sqlite' => $dir . '/t.sqlite']);
$flow = new Flow($db);
$login = $flow->login('mol', 'ken', 'Test123456789');
check($login['ok'] === true, 'ken login');
$ken = $flow->session($login['token']);
$bad = $flow->login('mol', 'ken', 'wrong-password');
check($bad['ok'] === false, 'bad password');
$cat = $db->one("SELECT id FROM categories WHERE name = 'Technisch probleem'");
$reason = $db->one('SELECT id FROM reasons LIMIT 1');
$created = $flow->createCase($ken, [
    'route' => 'tbo', 'service_case' => 'S-10000001', 'customer_name' => 'Jan Peeters',
    'customer_number' => '12345678', 'phone' => '+3211234567', 'email' => 'MISSING EMAIL',
    'tbo' => ['text' => 'Klant wil de lijn opzeggen.', 'error' => 'geen sync'],
], null);
check($created['ok'] === true, 'create tbo');
$closeWaiting = $flow->close($ken, $created['id'], 'niet bereikt vandaag');
check($closeWaiting['ok'] === false, 'cannot close waiting');
$resolvedCase = $flow->resolve($ken, $created['id']);
check($resolvedCase['ok'] === true, 'employee resolves tbo');
$bo = $flow->createCase($ken, [
    'route' => 'internal', 'customer_name' => 'An Janssens', 'customer_number' => '87654321',
    'phone' => '+32476123456', 'email' => 'an@example.be', 'category_id' => $cat['id'], 'reason_id' => $reason['id'],
    'description' => 'Interne aanvraag voor backoffice.',
], null);
check($bo['ok'] === true, 'create backoffice case');
check($flow->resolve($ken, $bo['id'])['ok'] === false, 'employee cannot resolve backoffice');
$linsy = $flow->session($flow->login('heusden', 'linsy', 'Test123456789')['token']);
check($flow->resolve($linsy, $bo['id'])['ok'] === true, 'backoffice resolves');
$item = $db->one('SELECT * FROM cases WHERE id = ?', [$bo['id']]);
$employeePills = Rules::pills($item, 'employee');
check($employeePills[0][0] === 'Resolved' && $employeePills[1][0] === 'Follow-up', 'employee sees follow-up');
$boPills = Rules::pills($item, 'backoffice');
check($boPills[0][0] === 'Follow-up by Employee' && $boPills[0][1] === 'neutral', 'backoffice sees plain follow-up');
$other = $flow->createCase($flow->session($flow->login('diest', 'ken', 'Test123456789')['token']), [
    'route' => 'tbo', 'service_case' => 'S-10000002', 'customer_name' => 'Piet Jans',
    'customer_number' => '11223344', 'phone' => '+3211234567', 'email' => 'piet@example.be',
    'tbo' => ['text' => 'Klant wil een nieuwe afspraak.', 'error' => 'geen slot'],
], null);
check($other['ok'] === true, 'case in other location');
$kenDiest = $flow->session($flow->login('diest', 'ken', 'Test123456789')['token']);
check($flow->resolve($kenDiest, $other['id'])['ok'] === true, 'resolve other location');
check($flow->contact($kenDiest, $other['id'], 'contacted', '', false, '')['ok'] === true, 'reach customer there');
$kenMol = $flow->session($flow->login('mol', 'ken', 'Test123456789')['token']);
$blocked = $flow->close($kenMol, $other['id'], '');
check($blocked['ok'] === false && $blocked['error'] === Rules::UNHANDLED, 'other location blocked');
$stop = Catalog::build([[
    'address' => 'Kerkstraat 1 Mol', 'brand' => 'telenet', 'segment' => 'residential',
    'productIds' => ['telenet/residential/internet/hfc/basic'],
]], 'stop');
check($stop['ok'] === false, 'internet needs tv');
$double = Catalog::build([[
    'address' => 'Kerkstraat 1 Mol', 'brand' => 'telenet', 'segment' => 'residential',
    'productIds' => ['telenet/residential/entertainment/streamz-basic', 'telenet/residential/entertainment/streamz-premium'],
]], 'stop');
check($double['ok'] === false, 'one streaming variant');
$base = Catalog::build([[
    'address' => 'Kerkstraat 1 Mol', 'brand' => 'base', 'segment' => 'residential',
    'productIds' => ['base/residential/tv/app', 'base/residential/tv/box'],
]], 'stop');
check($base['ok'] === false, 'one base tv');
$okStop = Catalog::build([[
    'address' => 'Kerkstraat 1 Mol', 'brand' => 'telenet', 'segment' => 'residential',
    'productIds' => ['telenet/residential/phone/vaste-lijn'],
    'landlines' => ['+3211234567'],
]], 'stop');
check($okStop['ok'] === true && str_contains($okStop['value'], 'Internationaal bellen voor vaste lijn'), 'landline stops international calling');
$book = Catalog::build([[
    'address' => 'Nieuwstraat 4 Diest', 'brand' => 'telenet', 'segment' => 'residential',
    'productIds' => ['telenet/residential/mobile/basic'],
    'ports' => ['telenet/residential/mobile/basic' => ['kind' => 'port', 'number' => '+32476123456', 'provider' => 'Proximus', 'oldCustomer' => 'AB12', 'oldSim' => 'SIM1', 'sim' => 'SIM2']],
]], 'book');
check($book['ok'] === true && str_contains($book['value'], 'Port-in'), 'port-in booking');

echo "ALL PASSED\n";
