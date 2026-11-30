<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Domain;

use Stringable;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * Text of a payment QR code by ГОСТ Р 56042-2014: "ST00012|Name=...|PersonalAcc=...|BankName=...|BIC=...|
 * CorrespAcc=...|Sum=...". Banking apps read it and fill in a transfer by bank details.
 *
 * The text is UTF-8 (flag 2 of the service block). Render it with any QR library, for example chillerlan/php-qrcode.
 * A payment QR code that cannot be paid is not created: the account key is checked against the BIK, the
 * correspondent account must belong to the bank, and every value fits the limits of the standard.
 */
final readonly class PaymentQr implements Stringable
{
    /** Format "ST", version "0001", character set 2 (UTF-8). The separator follows. */
    private const string SERVICE_BLOCK = 'ST00012';

    /**
     * Separators to choose from when a value contains the default "|" (section 5.2.2): graphic ASCII characters
     * that cannot be part of an alias. "=" is not one: it joins an alias and its value.
     */
    private const array SEPARATORS = ['|', '#', ';', '^', '~', '@', '!', '*', '$', '%', '&', '+', '/', '\\', '`', '{', '}', '[', ']', '<', '>', '?'];

    /** Maximum length of BankName (table 2); longer names of the directory are shortened by PaymentQrFactory. */
    public const int MAX_BANK_NAME = 45;

    /** Maximum length of the other fields filled from the arguments of create() (tables 2 and В.1). */
    private const int MAX_NAME = 160;
    private const int MAX_PURPOSE = 210;

    /** Capacity of the largest QR code: version 40, error correction L, binary mode. Levels M, Q, H hold less. */
    public const int MAX_BYTES = 2953;

    /** Rouble codes: Sum is in kopecks. */
    private const array ROUBLE_CODES = ['810', '643'];

    /** Fields create() fills itself; an additional field may not repeat them. Aliases are case-insensitive. */
    private const array OWN_FIELDS = ['name', 'personalacc', 'bankname', 'bic', 'correspacc', 'sum', 'purpose', 'payeeinn', 'kpp'];

    /** Maximum length of the additional fields whose format is set by УФЭБС (table В.1), by lower-case alias. */
    private const array MAX_ADDITIONAL = [
        'payerinn' => 12,
        'drawerstatus' => 2,
        'cbc' => 20,
        'oktmo' => 11,
        'paytreason' => 2,
        'taxperiod' => 10,
        'docno' => 15,
        'docdate' => 10,
        'taxpaytkind' => 2,
    ];

    /**
     * @param non-empty-array<string, string> $fields aliases and values in the order of the code
     */
    private function __construct(
        private array $fields,
        public string $separator,
    ) {}

    /**
     * @param AccountNumber|null $correspondentAccount the correspondent account of the bank (for a Federal Treasury
     *                                                 office, its single treasury account 40102); null when the
     *                                                 bank has none, which the code writes as "0"
     * @param array<string, string> $extra additional fields of the standard by alias, string values: "PayerAddress", "LastName",
     *                                     "CBC", "OKTMO", "UIN", ... or your own aliases (Latin letters, digits, "_")
     *
     * @throws InvalidPaymentDetails
     * @throws InvalidRequisite when the account key does not match the BIK
     */
    public static function create(
        string $payeeName,
        AccountNumber $account,
        Bik $bik,
        string $bankName,
        ?AccountNumber $correspondentAccount,
        ?Amount $amount = null,
        ?string $purpose = null,
        ?Inn $payeeInn = null,
        ?Kpp $kpp = null,
        array $extra = [],
    ): self {
        self::assertAccount($account, $bik);

        $fields = [
            'Name' => self::text('Name', $payeeName, self::MAX_NAME),
            'PersonalAcc' => $account->value,
            'BankName' => self::text('BankName', $bankName, self::MAX_BANK_NAME),
            'BIC' => $bik->value,
            'CorrespAcc' => self::correspondentAccount($correspondentAccount, $bik),
        ];

        $optional = [
            'Sum' => $amount instanceof Amount ? (string) $amount->kopecks : null,
            'Purpose' => $purpose === null ? null : self::text('Purpose', $purpose, self::MAX_PURPOSE),
            'PayeeINN' => $payeeInn?->value,
            'KPP' => $kpp?->value,
        ];

        $fields += array_filter($optional, static fn(?string $value): bool => $value !== null);
        $fields += self::additionalFields($extra);

        $qr = new self($fields, self::separatorFor($fields));
        $bytes = \strlen($qr->toString());

        if ($bytes > self::MAX_BYTES) {
            throw new InvalidPaymentDetails(null, \sprintf(
                'the text takes %d bytes, more than the %d bytes of the largest QR code',
                $bytes,
                self::MAX_BYTES,
            ));
        }

        return $qr;
    }

    /**
     * Aliases and values in the order of the code.
     *
     * @return non-empty-array<string, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    public function toString(): string
    {
        $pairs = array_map(
            static fn(string $alias, string $value): string => $alias . '=' . $value,
            array_keys($this->fields),
            $this->fields,
        );

        return self::SERVICE_BLOCK . $this->separator . implode($this->separator, $pairs);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    private static function assertAccount(AccountNumber $account, Bik $bik): void
    {
        if (!ctype_digit($account->value)) {
            throw InvalidPaymentDetails::field('PersonalAcc', 'the account must be 20 digits, without a clearing currency letter');
        }

        if (!\in_array($account->currencyCode(), self::ROUBLE_CODES, true)) {
            throw InvalidPaymentDetails::field('PersonalAcc', 'the account must be in roubles (currency code 810 or 643): the sum is in kopecks');
        }

        if (!$account->matches($bik)) {
            throw InvalidRequisite::checksum(RequisiteType::AccountNumber, $account->value);
        }
    }

    private static function correspondentAccount(?AccountNumber $account, Bik $bik): string
    {
        if (!$account instanceof AccountNumber) {
            return '0';
        }

        if (!ctype_digit($account->value) || !$account->isCorrespondentAccountOf($bik)) {
            throw InvalidPaymentDetails::field(
                'CorrespAcc',
                \sprintf('%s is not the correspondent account of the bank with BIK %s', $account->value, $bik->value),
            );
        }

        return $account->value;
    }

    /**
     * @param array<array-key, mixed> $extra
     *
     * @return array<string, string>
     */
    private static function additionalFields(array $extra): array
    {
        $fields = [];

        foreach ($extra as $alias => $value) {
            $alias = (string) $alias;
            $key = strtolower($alias);

            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $alias) !== 1 || \in_array($key, self::OWN_FIELDS, true)) {
                throw InvalidPaymentDetails::field($alias, 'the alias must start with a Latin letter, have only Latin letters, digits or "_" and must not repeat a field set by the arguments');
            }

            if (!\is_string($value)) {
                throw InvalidPaymentDetails::field($alias, 'the value must be a string (an integer would lose leading zeros)');
            }

            if (isset($fields[$key])) {
                throw InvalidPaymentDetails::field($alias, 'the alias is given twice');
            }

            $fields[$key] = [$alias, self::text($alias, $value, self::MAX_ADDITIONAL[$key] ?? null)];
        }

        return array_column(array_values($fields), 1, 0);
    }

    /**
     * Text without spaces around it (non-breaking ones too); the length is counted in characters, as the standard
     * does. Control and invisible formatting characters are refused: a right-to-left override could show the payer
     * another payee name than the one in the code.
     */
    private static function text(string $field, string $value, ?int $maxLength): string
    {
        $text = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);
        $length = $text === null ? false : preg_match_all('/./su', $text);

        if ($text === null || $length === false) {
            throw InvalidPaymentDetails::field($field, 'the value is not valid UTF-8');
        }

        if ($length === 0) {
            throw InvalidPaymentDetails::field($field, 'the value is empty');
        }

        if ($maxLength !== null && $length > $maxLength) {
            throw InvalidPaymentDetails::field($field, \sprintf('the value is longer than %d characters', $maxLength));
        }

        if (preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', $text) === 1) {
            throw InvalidPaymentDetails::field($field, 'the value has control or invisible characters such as a line break or a direction mark');
        }

        return $text;
    }

    /**
     * @param array<string, string> $fields
     */
    private static function separatorFor(array $fields): string
    {
        $values = implode('', $fields);
        $free = array_filter(self::SEPARATORS, static fn(string $separator): bool => !str_contains($values, $separator));

        return array_values($free)[0]
            ?? throw new InvalidPaymentDetails(null, 'every separator character occurs in the values');
    }
}
