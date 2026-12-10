<?php
declare(strict_types=1);

final class Rules
{
    public const SHOP_CLOSED = 'Je kan pas morgen opnieuw inloggen.';
    public const UNHANDLED = 'Je hebt in deze vestiging nog open Service Cases die niet behandeld zijn.';
    public const THIRD = 'After the third attempt the project owner decides whether the Service Case is closed.';

    public static function shopClosed(string $role, ?DateTimeInterface $now = null, string $close = '19:05'): bool
    {
        if (in_array($role, ['superuser', 'admin', 'manager'], true)) return false;
        $now ??= getenv('CF_NOW') ? new DateTimeImmutable((string) getenv('CF_NOW')) : new DateTimeImmutable('now');
        $clock = self::brussels($now);
        [$hour, $minute] = self::closeParts($close);
        return $clock['hour'] > $hour || ($clock['hour'] === $hour && $clock['minute'] >= $minute);
    }

    public static function closeParts(string $close): array
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($close), $match)) return [19, 5];
        $hour = (int) $match[1];
        $minute = (int) $match[2];
        if ($hour > 23 || $minute > 59) return [19, 5];
        return [$hour, $minute];
    }

    public static function brussels(DateTimeInterface $now): array
    {
        $z = (new DateTimeImmutable('@' . $now->getTimestamp()))->setTimezone(new DateTimeZone('Europe/Brussels'));
        return ['hour' => (int) $z->format('G'), 'minute' => (int) $z->format('i'), 'second' => (int) $z->format('s')];
    }

    public static function passwordError(string $password, bool $relaxed = false): ?string
    {
        if ($password === '') return 'Enter a password.';
        if (strlen($password) > 128) return 'The password is too long.';
        if ($relaxed) return null;
        if (strlen($password) < 12) return 'The password must contain at least 12 characters.';
        if (!preg_match('/[A-Z]/', $password)) return 'The password must contain at least one uppercase letter.';
        if (!preg_match('/[a-z]/', $password)) return 'The password must contain at least one lowercase letter.';
        if (!preg_match('/[0-9]/', $password)) return 'The password must contain at least one number.';
        if (!preg_match('/[^A-Za-z0-9]/', $password)) return 'The password must contain at least one special character.';
        return null;
    }

    public static function parseServiceCase(string $raw): array
    {
        $value = strtoupper(preg_replace('/\s+/', '', trim($raw)) ?? '');
        if ($value === '') return self::fail('A Service Case number is required for a TBO Service Case.');
        if (!preg_match('/^(S|SS)-\d{5,12}$/', $value)) return self::fail('Use the format S- or SS- followed by 5 to 12 digits. For example S-12345678.');
        return self::ok($value);
    }

    public static function parseEmail(string $raw): array
    {
        $trimmed = trim($raw);
        if (strtoupper($trimmed) === 'MISSING EMAIL') return self::ok('MISSING EMAIL');
        $value = strtolower($trimmed);
        if (!preg_match('/^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/', $value)) return self::fail('The email address is invalid.');
        [$local, $domain] = explode('@', $value, 2);
        if ($local === '' || str_starts_with($local, '.') || str_ends_with($local, '.') || str_contains($local, '..') || str_contains($domain, '..')) {
            return self::fail('The email address is invalid.');
        }
        foreach (explode('.', $domain) as $part) {
            if ($part === '' || str_starts_with($part, '-') || str_ends_with($part, '-')) return self::fail('The email address is invalid.');
        }
        return self::ok($value);
    }

    public static function formatMobile(string $raw): array
    {
        $compact = preg_replace('/[\s().\/-]/', '', $raw) ?? '';
        if (!preg_match('/^\+324\d{8}$/', $compact)) return self::fail('The mobile number must be a valid Belgian +32 number, for example +32476123456.');
        return self::ok($compact);
    }

    public static function parseLandline(string $raw): array
    {
        $compact = preg_replace('/[\s().\/-]/', '', $raw) ?? '';
        if (!preg_match('/^\+32\d{8}$/', $compact)) return self::fail('The landline must be a +32 number, for example +3211234567.');
        return self::ok($compact);
    }

    public static function parseContact(string $raw): array
    {
        $compact = preg_replace('/[\s().\/-]/', '', $raw) ?? '';
        if (!preg_match('/^\+32\d{8,9}$/', $compact)) return self::fail('The contact number must be a valid +32 number.');
        if (strlen($compact) === 12) return self::formatMobile($compact);
        return self::ok($compact);
    }

    public static function formatMac(string $raw): array
    {
        $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', $raw) ?? '');
        if (strlen($hex) !== 12 || $hex === '000000000000' || $hex === 'FFFFFFFFFFFF') {
            return self::fail('The modem MAC address must be 12 hexadecimal characters, for example A1B2C3D4E5F6.');
        }
        if (hexdec(substr($hex, 0, 2)) & 1) return self::fail('The modem MAC address is not a valid device address.');
        return self::ok(implode(':', str_split($hex, 2)));
    }

    public static function parseBelgianAccount(string $raw): array
    {
        $compact = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', $raw) ?? '');
        $iban = preg_match('/^\d{12}$/', $compact) ? self::ibanFromBban($compact) : $compact;
        if (!preg_match('/^BE\d{14}$/', $iban)) return self::fail('Enter a valid Belgian account number, for example BE68 5390 0754 7034.');
        $bban = substr($iban, 4);
        if (!self::nationalOk($bban) || self::mod97($bban . '1114' . substr($iban, 2, 2)) !== 1) {
            return self::fail('Enter a valid Belgian account number, for example BE68 5390 0754 7034.');
        }
        return self::ok(trim(preg_replace('/(.{4})/', '$1 ', $iban) ?? ''));
    }

    public static function buildMove(array $input): array
    {
        $old = trim((string) ($input['oldAddress'] ?? ''));
        $new = trim((string) ($input['newAddress'] ?? ''));
        if (strlen($old) < 5 || strlen($old) > 200) return self::fail('Old address is required.');
        if (strlen($new) < 5 || strlen($new) > 200) return self::fail('New address is required.');
        $scope = (string) ($input['scope'] ?? '');
        if (!in_array($scope, ['all', 'fixed', 'mobile'], true)) return self::fail('Choose all services, fixed services only, or mobile services only.');
        $install = $scope === 'mobile' ? 'selfstarter' : (string) ($input['install'] ?? '');
        if (!in_array($install, ['selfstarter', 'comfort'], true)) return self::fail('Choose Selfstarter or Comfort.');
        $services = $scope === 'all' ? 'Alle diensten verhuizen' : ($scope === 'fixed' ? 'Enkel vaste diensten verhuizen' : 'Enkel mobiele diensten verhuizen');
        $lines = ["Oud adres: $old", "Nieuw adres: $new", "Diensten: $services"];
        if ($scope === 'mobile') {
            $numbers = [];
            foreach ((array) ($input['mobiles'] ?? []) as $item) {
                $item = trim((string) $item);
                if ($item === '') continue;
                $parsed = self::formatMobile($item);
                if (!$parsed['ok']) return $parsed;
                $numbers[$parsed['value']] = true;
            }
            if (!$numbers) return self::fail('Add at least one mobile number.');
            $lines[] = 'Mobile numbers: ' . implode(', ', array_keys($numbers));
        }
        $lines[] = 'Installatie: ' . ($install === 'selfstarter' ? 'Selfstarter' : 'Comfort');
        if ($install === 'selfstarter' && $scope !== 'mobile') {
            $mac = self::formatMac((string) ($input['mac'] ?? ''));
            if (!$mac['ok']) return $mac;
            $lines[] = 'MAC-adres modem: ' . $mac['value'];
        }
        return self::ok(implode("\n", $lines));
    }

    public static function phaseLabel(array $item): string
    {
        if (($item['phase'] ?? '') === 'closed') {
            $name = trim((string) ($item['closed_by_name'] ?? ''));
            if (($item['closed_by_kind'] ?? '') === 'backoffice') return trim("Closed by Backoffice $name");
            return trim("Closed by $name");
        }
        if (($item['phase'] ?? '') === 'resolved') return 'Resolved';
        if (($item['route'] ?? '') === 'internal') return 'Waiting for Backoffice';
        return 'Waiting for TBO';
    }

    public static function pills(array $item, string $viewer): array
    {
        if ($viewer === 'backoffice' && ($item['route'] ?? '') === 'internal' && ($item['phase'] ?? '') === 'resolved') {
            $tone = !empty($item['escalated_72']) ? 'hot' : (!empty($item['escalated_48']) ? 'tbo' : 'neutral');
            return [['Follow-up by Employee', $tone]];
        }
        $phase = self::phaseLabel($item);
        $tone = ($item['phase'] ?? '') === 'resolved' ? 'ok' : (($item['route'] ?? '') === 'internal' ? 'bo' : (($item['phase'] ?? '') === 'closed' ? 'neutral' : 'tbo'));
        $pills = [[$phase, $tone]];
        if (($item['phase'] ?? '') !== 'closed' && !empty($item['followup_active'])) $pills[] = ['Follow-up', 'hot'];
        elseif (in_array($item['route'] ?? '', ['tbo', 'internal'], true) && ($item['phase'] ?? '') === 'resolved') $pills[] = ['Follow-up', 'tbo'];
        return $pills;
    }

    public static function cardBorder(string $label, int $count): string
    {
        if ($label === 'Closed Cases') return 'blue';
        if ($label === 'My Urgent Work') return $count >= 4 ? 'red' : ($count >= 1 ? 'orange' : 'blue');
        if ($label === 'My Work') return $count >= 5 ? 'red' : ($count >= 2 ? 'orange' : 'blue');
        return 'line';
    }

    /** @param array{route:string,phase:string,step:int,lastKind:?string,closeReady:bool} $state */
    public static function applyContact(array $state, string $action, string $comment = ''): array
    {
        if ($state['phase'] === 'closed') return self::fail('This Service Case is already closed.');
        if ($state['route'] === 'internal' && $state['phase'] === 'waiting') return self::fail('An internal Service Case first waits for Backoffice.');
        if ($action === 'contacted' || $action === 'voicemail') {
            if ($state['route'] === 'tbo' && $state['phase'] === 'waiting') return self::fail('Set this Service Case to Resolved only after TBO has solved it in Pega.');
            if ($state['step'] !== 0 || $state['lastKind']) return self::fail('This contact action is no longer available.');
            if ($action === 'voicemail') {
                $state['step'] = 1;
                $state['lastKind'] = 'voicemail';
                $state['closeReady'] = false;
                return self::ok($state);
            }
            $state['phase'] = 'resolved';
            $state['lastKind'] = 'contacted';
            $state['closeReady'] = true;
            $state['step'] = 0;
            return self::ok($state);
        }
        if ($action === 'first') {
            if ($state['step'] !== 0 || $state['lastKind']) return self::fail('The first attempt is already recorded.');
            $state['step'] = 1;
            $state['lastKind'] = 'first';
            $state['closeReady'] = false;
            return self::ok($state);
        }
        if ($action === 'second') {
            if ($state['step'] !== 1) return self::fail('Record the first attempt first.');
            if (strlen(trim($comment)) < 10) return self::fail('Commentaar moet minstens 10 tekens bevatten.');
            $state['step'] = 2;
            $state['lastKind'] = 'second';
            return self::ok($state);
        }
        if ($state['step'] >= 3) return self::fail('Er zijn maximaal drie contactpogingen.');
        if ($state['step'] !== 2) return self::fail('Record the second attempt first.');
        if (strlen(trim($comment)) < 10) return self::fail('Commentaar moet minstens 10 tekens bevatten.');
        $state['step'] = 3;
        $state['lastKind'] = 'third';
        $state['closeReady'] = true;
        return self::ok($state);
    }

    public static function canClose(array $state, ?string $action = null): array
    {
        if ($state['phase'] === 'closed') return self::fail('This Service Case is already closed.');
        if ($state['route'] === 'tbo' && $state['phase'] === 'waiting') return self::fail('A Service Case that is Waiting for TBO cannot be closed.');
        if ($state['route'] === 'internal' && $state['phase'] === 'waiting') return self::fail('A Service Case that is Waiting for Backoffice cannot be closed.');
        if ($action === 'second' && $state['lastKind'] === 'second') return ['ok' => true];
        if ($state['lastKind'] === 'contacted' || !empty($state['closeReady']) || $state['step'] >= 3) return ['ok' => true];
        return self::fail('This Service Case cannot be closed yet.');
    }

    public static function unreachedReason(string $reason): array
    {
        $value = trim($reason);
        if (strlen($value) < 10) return self::fail('Note why the Service Case is closed without reaching the customer.');
        return self::ok($value);
    }

    public static function followupBlocks(array $attempts): bool
    {
        foreach ($attempts as $count) if ($count < 2) return true;
        return false;
    }

    public static function nextEscalation(array $input): array
    {
        $flags = $input['flags'];
        $newly = [];
        if ($input['phase'] === 'waiting' && $input['route'] === 'tbo' && $input['elapsed'] >= $input['tbo'] && empty($flags['tbo'])) {
            $flags['tbo'] = true;
            $newly[] = 'tbo';
        }
        if ($input['route'] === 'internal' && $input['phase'] === 'resolved') {
            if ($input['elapsed'] >= $input['h48'] && empty($flags['h48'])) { $flags['h48'] = true; $newly[] = 'h48'; }
            if ($input['elapsed'] >= $input['h72'] && empty($flags['h72'])) { $flags['h72'] = true; $newly[] = 'h72'; }
        }
        return ['newly' => $newly, 'flags' => $flags, 'followup' => !empty($flags['tbo']) || !empty($flags['h48']) || !empty($flags['h72'])];
    }

    private static function mod97(string $numeric): int
    {
        $rest = 0;
        foreach (str_split($numeric) as $char) $rest = ($rest * 10 + (int) $char) % 97;
        return $rest;
    }

    private static function nationalOk(string $bban): bool
    {
        $body = (int) substr($bban, 0, 10);
        $tail = (int) substr($bban, 10);
        return $tail === ($body % 97 ?: 97);
    }

    private static function ibanFromBban(string $bban): string
    {
        $check = 98 - self::mod97($bban . '111400');
        return 'BE' . str_pad((string) $check, 2, '0', STR_PAD_LEFT) . $bban;
    }

    private static function ok(mixed $value): array { return ['ok' => true, 'value' => $value]; }
    private static function fail(string $error): array { return ['ok' => false, 'error' => $error]; }
}
