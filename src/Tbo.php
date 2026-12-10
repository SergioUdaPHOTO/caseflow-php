<?php
declare(strict_types=1);

final class Tbo
{
    public static function build(array $answers, string $firstName, string $location, string $phone = ''): array
    {
        $firstName = trim($firstName);
        $location = trim($location);
        if ($firstName === '' || $location === '') return ['ok' => false, 'error' => 'The handover could not be signed.'];
        $text = trim((string) ($answers['text'] ?? ''));
        $error = trim((string) ($answers['error'] ?? ''));
        if (strlen($text) < 10) return ['ok' => false, 'error' => 'Fill in the free text.'];
        if (strlen($text) > 3500) return ['ok' => false, 'error' => 'The free text is too long.'];
        if (strlen($error) > 800) return ['ok' => false, 'error' => 'The error is too long.'];
        $callback = trim($phone) !== '' ? trim($phone) : '[Callback]';
        $lines = ['Dag collega,', '', $text, ''];
        if ($error !== '') {
            $lines[] = 'Error: ' . $error;
            $lines[] = '';
        }
        array_push($lines, '- Callback: ' . $callback, '', 'Alvast bedankt!', '', $firstName, 'POS: AUVA ' . $location);
        $value = implode("\n", $lines);
        if (strlen($value) > 4000) return ['ok' => false, 'error' => 'The handover is too long.'];
        return ['ok' => true, 'value' => $value, 'title' => 'TBO'];
    }
}
