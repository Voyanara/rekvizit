<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use LibXMLError;
use Override;
use ValueError;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectoryParser;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\DirectorySnapshot;
use XMLReader;

/**
 * Reads the Bank of Russia BIC directory in the ED807 format (УФЭБС) with a streaming XML reader.
 * The encoding (WINDOWS-1251) is taken from the XML declaration. Unknown attributes and elements are ignored.
 */
final class Ed807Parser implements DirectoryParser
{
    /**
     * Every УФЭБС album since 2008 uses "urn:cbr-ru:ed:v2.0". A minor version (v2.1) would keep the structure,
     * so any v2.x is read; another major version is refused and the installed copy stays.
     */
    private const string NAMESPACE_PREFIX = 'urn:cbr-ru:ed:v2.';
    private const string FULL_DIRECTORY = 'FIRR';

    #[Override]
    public function parse(string $xml): DirectorySnapshot
    {
        if (trim($xml) === '') {
            throw DirectoryUpdateFailed::invalidFile('the file is empty');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);

            if (!$reader instanceof XMLReader) {
                throw DirectoryUpdateFailed::invalidFile('the XML could not be opened');
            }

            return $this->read($reader);
        } catch (ValueError $error) {
            throw DirectoryUpdateFailed::invalidFile($error->getMessage());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function read(XMLReader $reader): DirectorySnapshot
    {
        $date = null;
        $banks = [];
        $entry = null;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'BICDirectoryEntry' && $entry instanceof Ed807Entry) {
                    $banks[] = $entry->toBank();
                    $entry = null;
                }

                continue;
            }

            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if (!$date instanceof \DateTimeImmutable) {
                $date = $this->readHeader($reader);

                continue;
            }

            $entry = $this->readElement($reader, $entry);
        }

        $this->assertWellFormed();

        if (!$date instanceof \DateTimeImmutable) {
            throw DirectoryUpdateFailed::invalidFile('no XML content was found');
        }

        $banks = array_values(array_filter($banks, static fn(?Bank $bank): bool => $bank instanceof Bank));

        if ($banks === []) {
            throw DirectoryUpdateFailed::invalidFile('the directory has no participants');
        }

        return new DirectorySnapshot($date, $banks);
    }

    private function readHeader(XMLReader $reader): \DateTimeImmutable
    {
        if ($reader->localName !== 'ED807' || !str_starts_with($reader->namespaceURI, self::NAMESPACE_PREFIX)) {
            throw DirectoryUpdateFailed::invalidFile(\sprintf(
                'the root element is "%s" in the namespace "%s", not an ED807 directory (%s*)',
                $reader->name,
                $reader->namespaceURI,
                self::NAMESPACE_PREFIX,
            ));
        }

        $type = $reader->getAttribute('InfoTypeCode');

        if ($type !== self::FULL_DIRECTORY) {
            throw DirectoryUpdateFailed::invalidFile(\sprintf(
                'expected the full directory (InfoTypeCode="%s"), got "%s"',
                self::FULL_DIRECTORY,
                $type ?? '',
            ));
        }

        return DirectoryDate::parse($reader->getAttribute('EDDate'))
            ?? throw DirectoryUpdateFailed::invalidFile('the directory date (EDDate) is missing');
    }

    private function readElement(XMLReader $reader, ?Ed807Entry $entry): ?Ed807Entry
    {
        if ($reader->localName === 'BICDirectoryEntry') {
            return $reader->isEmptyElement ? null : new Ed807Entry((string) $reader->getAttribute('BIC'));
        }

        if (!$entry instanceof Ed807Entry) {
            return null;
        }

        match ($reader->localName) {
            'ParticipantInfo' => $entry->participant = $this->attributes($reader),
            'RstrList' => $entry->addRestriction($reader->getAttribute('Rstr'), $reader->getAttribute('RstrDate')),
            'SWBICS' => $entry->addSwift($reader->getAttribute('SWBIC'), $reader->getAttribute('DefaultSWBIC') === '1'),
            'Accounts' => $entry->addAccount($this->attributes($reader)),
            'AccRstrList' => $entry->addAccountRestriction(
                $reader->getAttribute('AccRstr'),
                $reader->getAttribute('AccRstrDate'),
                $reader->getAttribute('SuccessorBIC'),
            ),
            default => null,
        };

        return $entry;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(XMLReader $reader): array
    {
        $attributes = [];

        while ($reader->moveToNextAttribute()) {
            $attributes[$reader->localName] = $reader->value;
        }

        $reader->moveToElement();

        return $attributes;
    }

    private function assertWellFormed(): void
    {
        $errors = array_filter(libxml_get_errors(), static fn(LibXMLError $error): bool => $error->level !== LIBXML_ERR_WARNING);
        $error = array_values($errors)[0] ?? null;

        if ($error instanceof LibXMLError) {
            throw DirectoryUpdateFailed::invalidFile(\sprintf('malformed XML at line %d: %s', $error->line, trim($error->message)));
        }
    }
}
