<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use InvalidArgumentException;

/**
 * A search query for a bank name: "сбер", "тбанк", "альфа екатеринбург". Every word must be in the name;
 * case, the letter "ё", quotes and punctuation are ignored.
 */
final readonly class BankNameQuery
{
    /** Longer queries are not names; the limit also bounds the work of one search. */
    private const int MAX_BYTES = 200;

    /** Raw input above this size is rejected before it is normalized (a huge autocomplete request). */
    private const int MAX_INPUT_BYTES = 1000;

    /**
     * Lower case without ext-mbstring: Cyrillic letters by this map, Latin ones by strtolower().
     * Also joins "и" + combining breve and "е" + combining diaeresis (text copied from PDF files)
     * and treats "ё" as "е".
     */
    private const array LOWER_CASE = [
        "И\u{0306}" => 'й', "и\u{0306}" => 'й', "Е\u{0308}" => 'е', "е\u{0308}" => 'е',
        'А' => 'а', 'Б' => 'б', 'В' => 'в', 'Г' => 'г', 'Д' => 'д', 'Е' => 'е', 'Ё' => 'е', 'Ж' => 'ж',
        'З' => 'з', 'И' => 'и', 'Й' => 'й', 'К' => 'к', 'Л' => 'л', 'М' => 'м', 'Н' => 'н', 'О' => 'о',
        'П' => 'п', 'Р' => 'р', 'С' => 'с', 'Т' => 'т', 'У' => 'у', 'Ф' => 'ф', 'Х' => 'х', 'Ц' => 'ц',
        'Ч' => 'ч', 'Ш' => 'ш', 'Щ' => 'щ', 'Ъ' => 'ъ', 'Ы' => 'ы', 'Ь' => 'ь', 'Э' => 'э', 'Ю' => 'ю',
        'Я' => 'я', 'ё' => 'е',
        // Ukrainian, Belarusian and Kazakh letters that appear in names of foreign banks.
        'Є' => 'є', 'І' => 'і', 'Ї' => 'ї', 'Ґ' => 'ґ', 'Ў' => 'ў', 'Ә' => 'ә', 'Ғ' => 'ғ', 'Қ' => 'қ',
        'Ң' => 'ң', 'Ө' => 'ө', 'Ұ' => 'ұ', 'Ү' => 'ү', 'Һ' => 'һ',
    ];

    /**
     * @param non-empty-list<non-empty-string> $words
     */
    private function __construct(
        public array $words,
    ) {}

    /**
     * @throws InvalidArgumentException when the query is too long, not UTF-8 or has no letters or digits
     */
    public static function fromString(string $query): self
    {
        if (\strlen($query) > self::MAX_INPUT_BYTES) {
            throw self::tooLong();
        }

        if (preg_match('//u', $query) !== 1) {
            throw new InvalidArgumentException('The bank name query is not valid UTF-8.');
        }

        $normalized = self::normalize($query);

        if ($normalized === '') {
            throw new InvalidArgumentException('The bank name query is empty.');
        }

        if (\strlen($normalized) > self::MAX_BYTES) {
            throw self::tooLong();
        }

        /** @var non-empty-list<non-empty-string> $words */
        $words = array_values(array_unique(explode(' ', $normalized)));

        return new self($words);
    }

    /**
     * Lower case, "ё" as "е", every run of characters other than letters, combining marks and digits as one space.
     * Invalid UTF-8 gives an empty string.
     */
    public static function normalize(string $name): string
    {
        $words = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', strtolower(strtr($name, self::LOWER_CASE)));

        return trim($words ?? '');
    }

    /**
     * Whether every word of the query is in the text (normalized with normalize()).
     */
    public function matches(string $normalizedText): bool
    {
        return $this->containsEveryWord($normalizedText);
    }

    /**
     * 0: the name starts with the first word of the query; 1: every word of the query starts a word of the name;
     * 2: some word is only inside a word of the name. Lower is better.
     */
    public function relevance(string $normalizedName): int
    {
        if (str_starts_with($normalizedName, $this->words[0])) {
            return 0;
        }

        return $this->containsEveryWord(' ' . $normalizedName, ' ') ? 1 : 2;
    }

    /**
     * Whether every word of the query, after the prefix, occurs in the text.
     *
     * A loop rather than array_filter(): search calls it for every participant, and the loop stops at the first
     * missing word without building an array.
     */
    private function containsEveryWord(string $text, string $prefix = ''): bool
    {
        foreach ($this->words as $word) {
            if (!str_contains($text, $prefix . $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Sort key of a matching participant, lower is better: the relevance of the better of its names,
     * head offices before branches, then the name and the BIK.
     *
     * @return array{int, int, string, string}
     */
    public function rank(string $normalizedName, string $normalizedEnglishName, bool $isHeadOffice, string $bik): array
    {
        $relevance = min(
            $this->relevance($normalizedName),
            $normalizedEnglishName === '' ? 2 : $this->relevance($normalizedEnglishName),
        );

        return [$relevance, $isHeadOffice ? 0 : 1, $normalizedName, $bik];
    }

    private static function tooLong(): InvalidArgumentException
    {
        return new InvalidArgumentException(\sprintf('The bank name query is longer than %d bytes.', self::MAX_BYTES));
    }
}
