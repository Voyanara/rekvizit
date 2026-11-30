<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Symfony;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\InMemoryBankRepository;
use Voyanara\Rekvizit\Symfony\Constraint\BankAccount;
use Voyanara\Rekvizit\Symfony\Constraint\Bik;
use Voyanara\Rekvizit\Symfony\Constraint\BikValidator;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

final class BankingValidatorsTest extends TestCase
{
    public function test_bik_checks_the_format(): void
    {
        $validator = $this->validator(new BankDirectory(new InMemoryBankRepository()));

        self::assertCount(0, $validator->validate('044525225', new Bik()));
        self::assertSame(Bik::INVALID_ERROR, $validator->validate('0445252', new Bik())->get(0)->getCode());
    }

    public function test_bik_can_require_an_existing_and_active_bank(): void
    {
        $validator = $this->validator($this->installedDirectory());

        self::assertCount(0, $validator->validate('044525225', new Bik(check: Bik::EXISTS)));
        self::assertSame(Bik::NOT_FOUND_ERROR, $validator->validate('044525999', new Bik(check: Bik::EXISTS))->get(0)->getCode());
        self::assertCount(0, $validator->validate('043207777', new Bik(check: Bik::EXISTS)));
        self::assertSame(Bik::INACTIVE_ERROR, $validator->validate('043207777', new Bik(check: Bik::ACTIVE))->get(0)->getCode());
    }

    public function test_bik_existence_without_a_directory_explains_how_to_install_it(): void
    {
        $validator = $this->validator(new BankDirectory(new InMemoryBankRepository()));

        $this->expectException(BankDirectoryNotInstalled::class);

        $validator->validate('044525225', new Bik(check: Bik::EXISTS));
    }

    public function test_bank_account_is_checked_against_the_bik_property(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new PaymentDetails('044525225', '40702810938000000001')));

        $violations = $validator->validate(new PaymentDetails('044525974', '40702810938000000001'));
        self::assertCount(1, $violations);
        self::assertSame('account', $violations->get(0)->getPropertyPath());
        self::assertSame(BankAccount::INVALID_ERROR, $violations->get(0)->getCode());
    }

    public function test_bank_account_reads_the_bik_through_a_getter_and_from_arrays(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new PaymentDetailsWithGetter('044525225', '40702810938000000001')));
        self::assertCount(1, $validator->validate(new PaymentDetailsWithGetter('044525974', '40702810938000000001')));
    }

    public function test_bank_account_fails_without_a_bik(): void
    {
        $validator = Validation::createValidator();

        self::assertCount(1, $validator->validate('40702810938000000001', new BankAccount()));
    }

    public function test_an_unknown_bik_check_is_rejected(): void
    {
        $this->expectException(\Symfony\Component\Validator\Exception\ConstraintDefinitionException::class);

        /** @phpstan-ignore argument.type (an invalid check is the point of the test) */
        new Bik(check: 'alive');
    }

    private function validator(BankDirectory $directory): ValidatorInterface
    {
        $factory = new class ($directory) extends ConstraintValidatorFactory {
            public function __construct(
                private readonly BankDirectory $directory,
            ) {
                parent::__construct();
            }

            #[\Override]
            public function getInstance(\Symfony\Component\Validator\Constraint $constraint): ConstraintValidatorInterface
            {
                return $constraint instanceof Bik ? new BikValidator($this->directory) : parent::getInstance($constraint);
            }
        };

        return Validation::createValidatorBuilder()->setConstraintValidatorFactory($factory)->getValidator();
    }

    private function installedDirectory(): BankDirectory
    {
        $snapshot = (new Ed807Parser())->parse(ZipFixture::directoryXml());
        $repository = new InMemoryBankRepository();
        $repository->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), \count($snapshot->banks)));

        return new BankDirectory($repository);
    }
}
