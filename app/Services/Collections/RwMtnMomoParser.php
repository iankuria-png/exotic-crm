<?php

namespace App\Services\Collections;

use App\Support\PhoneNormalizer;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Rwanda MTN MoMoPay merchant 052520 receiving layouts reviewed from the office phone's own inbox (2 Dec 2026).
 * One SMS per payment, keyed by the 11-digit FT Id (older layouts: TxId / Financial Transaction Id).
 * MTN masks the payer number to its last three digits, so the payer identity is the registered wallet
 * name plus that suffix; the full number is never known. Upload authenticity is separate from funds evidence.
 */
class RwMtnMomoParser
{
    public const VERSION = 'rw-mtn-momo-v1';

    public const SENDER = 'M-Money';

    /** Payer as stated: "(*********912)" since 2024, rarely with a doubled ")" after it. */
    private const PAYER = '\((\*{3,}\d{2,4}|\+?\d{9,12})\)\s*\)?';

    /** Current (since Oct 2025): "You have received 10000 RWF from NAME (*********912) at 2026-12-02 10:13:17. [Message from sender: X.] Balance: 21890 RWF. [Fee 20 RWF.] FT Id: 32331415566. ET Id: -." */
    private const WALLET = '/^You have received (\d+) RWF from (.+?) '.self::PAYER.' at (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\.\s*(?:Message from sender:\s*(.*?)\.?\s*)?Balance:\s*(\d+) RWF\.\s*(?:Fee:?\s*\d+ RWF\.\s*)?FT Id:\s*(\d{9,13})\b/is';

    /** Jul 2024 – Oct 2025: "*161*TxId:23221935999*R*You have received 35000 RWF from NAME (*********641) on your mobile money account at 2025-10-01 15:20:14. Message from sender: .Your new balance:58705 RWF." */
    private const WALLET_TXID = '/^\*\d+\*TxId:(\d{9,13})\*R\*You have received (\d+) RWF from (.+?) '.self::PAYER.' on your mobile money account at (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\./is';

    /** Before Jul 2024: "… on your mobile money account at 2024-06-11 13:25:41. Message from sender: . Your new balance:3139475 RWF. Financial Transaction Id: 14329811841." */
    private const WALLET_V0 = '/^You have received (\d+) RWF from (.+?) '.self::PAYER.' on your mobile money account at (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\..*?Financial Transaction Id:\s*(\d{9,13})\b/is';

    public function parse(string $sender, string $body): array
    {
        if ($sender !== self::SENDER) {
            return ['kind' => 'unsupported', 'reason' => 'sender_not_supported'];
        }
        $body = trim($body);
        $plain = $this->withoutUssdPrefix($body);
        // Reversals win over credit-looking phrases. They name no transaction ID, so they are retained for
        // staff (amount and payer phone) without attaching to a receipt.
        if (preg_match('/^The transaction from (.*?) \((\+?\d{9,12})\) with (\d+) RWF has been reversed\b/is', $plain, $reversed)) {
            return ['kind' => 'hold', 'reference' => null, 'reason' => 'reversal_completed',
                'principal_minor' => $this->minorOrNull($reversed[3]), 'payer_phone' => $this->phone($reversed[2])];
        }
        if (preg_match('/^A reversal has been initiated for the transaction from (.*?) \((\+?\d{9,12})\) with (\d+) RWF\b/is', $plain, $request)) {
            return ['kind' => 'hold', 'reference' => null, 'reason' => 'reversal_or_hold',
                'principal_minor' => $this->minorOrNull($request[3]), 'payer_phone' => $this->phone($request[2])];
        }
        if (preg_match(self::WALLET, $body, $m)) {
            return $this->credit($m[7], $m[1], $m[2], $m[3], $m[4], 'wallet', $m[5] ?? '');
        }
        if (preg_match(self::WALLET_TXID, $body, $m)) {
            return $this->credit($m[1], $m[2], $m[3], $m[4], $m[5], 'wallet_txid');
        }
        if (preg_match(self::WALLET_V0, $body, $m)) {
            return $this->credit($m[5], $m[1], $m[2], $m[3], $m[4], 'wallet_v0');
        }
        if (preg_match('/^\d+ RWF transferred to /i', $plain)) {
            return ['kind' => 'unsupported', 'reason' => 'outgoing_transfer'];
        }

        return ['kind' => 'unsupported', 'reason' => $this->looksLikeCredit($body) ? 'unrecognized_credit' : 'unrecognized_layout'];
    }

    /**
     * Registered wallet name plus the stated last digits of the payer number: stable across payments from one
     * wallet, never a phone. A shared identity across different profiles surfaces as conflicting history.
     */
    public function identity(string $party, string $payer): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{M}\s]/u', ' ', mb_strtoupper($party))));
        $suffix = substr(preg_replace('/\D/', '', $payer), -3);
        if (mb_strlen($name) < 3 || strlen($suffix) !== 3
            || preg_match('/\b(?:BANK|MOMO|MOBILE MONEY|LIMITED|LTD|COMPANY|AGENT)\b/u', $name)) {
            return null;
        }

        return 'rw-momo-name:'.$name.'|'.$suffix;
    }

    /** Display evidence only: never changes the financial parser or grants identity authority. */
    public function payerDetails(string $sender, string $body): array
    {
        $credit = $this->parse($sender, $body);
        if (($credit['kind'] ?? '') !== 'credit') {
            return ['name' => null, 'party' => null, 'reference' => null, 'phone' => null];
        }
        $party = trim(preg_replace('/\s+/u', ' ', $credit['party']), " \t\n\r\0\x0B.");
        $name = preg_match('/^\p{L}[\p{L}\p{M}\s\x{2019}\x{0027}.\-]{1,179}$/uD', $party)
            && ! preg_match('/\b(?:bank|momo|mobile money|limited|ltd|company|agent)\b/iu', $party) ? $party : null;

        return ['name' => $name, 'party' => mb_substr($party, 0, 180), 'reference' => $credit['reference'], 'phone' => $credit['payer_phone'],
            // The sender's own note ("Message from sender"), like Ghana's Reference; never the masked number.
            'payer_reference' => $credit['note']];
    }

    /** Receiving-wallet balance stated after the credit ("Balance: 21890 RWF", older "Your new balance:58705 RWF"). */
    public function balanceMinor(string $body): ?int
    {
        if (preg_match('/(?:^|[.\s])Balance:\s*(\d+) RWF\./i', $body, $m) || preg_match('/Your new balance:\s*(\d+) RWF/i', $body, $m)) {
            return $this->minorOrNull($m[1], true);
        }

        return null;
    }

    /** A provider message that reads as an incoming payment but did not parse is template drift. */
    public function looksLikeCredit(string $body): bool
    {
        return (bool) preg_match('/^You have received\b.*\bRWF\b/is', $this->withoutUssdPrefix(trim($body)));
    }

    public function phone(?string $phone): ?string
    {
        $normalized = PhoneNormalizer::normalize((string) $phone, '250');

        // Rwanda mobile numbers: MTN 078/079, Airtel 072/073.
        return preg_match('/^2507[2389]\d{7}$/D', (string) $normalized) ? $normalized : null;
    }

    /** USSD session prefixes such as "*161*TxId:123*R*" or "*143*R*". */
    private function withoutUssdPrefix(string $body): string
    {
        return preg_replace('/^\*\d+\*(?:TxId:\d+\*)?[A-Z]\*/', '', $body);
    }

    private function credit(string $reference, string $amount, string $party, string $payer, string $local, string $family, string $note = ''): array
    {
        $minor = $this->minorOrNull($amount);
        $providerAt = $this->providerAt($local);
        if (! $minor || ! $providerAt) {
            return ['kind' => 'unsupported', 'reason' => 'invalid_principal_or_time'];
        }
        $phone = str_contains($payer, '*') ? null : $this->phone($payer);

        return ['kind' => 'credit', 'reference' => $reference, 'reference_raw' => $reference, 'principal_minor' => $minor, 'currency' => 'RWF',
            'payer_phone' => $phone, 'payer_identity' => $this->identity($party, $payer), 'payer_masked' => $phone ? null : $payer,
            'provider_at' => $providerAt, 'time_source' => 'provider', 'family' => $family, 'party' => $party,
            'note' => trim($note) !== '' ? mb_substr(trim($note), 0, 120) : null, 'version' => self::VERSION];
    }

    private function providerAt(string $local): ?string
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $local, new DateTimeZone('Africa/Kigali'));
        $errors = DateTimeImmutable::getLastErrors();

        return $time && ! ($errors && ($errors['warning_count'] || $errors['error_count']))
            ? $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
    }

    private function minorOrNull(string $amount, bool $allowZero = false): ?int
    {
        try {
            $minor = app(TzMpesaParser::class)->minor(rtrim($amount, '.'));
        } catch (CollectionException) {
            return null;
        }

        return $minor > 0 || ($allowZero && $minor === 0) ? $minor : null;
    }
}
