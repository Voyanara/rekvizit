<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Laravel\Facades\PaymentQr;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;

final class PaymentQrTest extends TestCase
{
    public function test_the_factory_is_a_singleton(): void
    {
        self::assertSame($this->app?->make(PaymentQrFactory::class), $this->app?->make(PaymentQrFactory::class));
    }

    public function test_the_facade_builds_a_payment_qr_code_from_the_installed_directory(): void
    {
        $this->installDirectory();

        $qr = PaymentQr::create('ООО "Три кита"', '40702810138250123017', '044525225', amount: Amount::rubles('1000'));

        self::assertStringStartsWith(
            'ST00012|Name=ООО "Три кита"|PersonalAcc=40702810138250123017|BankName=ПАО Сбербанк|BIC=044525225'
            . '|CorrespAcc=30101810400000000225|Sum=100000',
            $qr->toString(),
        );
    }

    public function test_asks_to_run_the_artisan_command_when_the_directory_is_missing(): void
    {
        $this->expectException(BankDirectoryNotInstalled::class);
        $this->expectExceptionMessage('php artisan rekvizit:update');

        PaymentQr::create('Получатель', '40702810138250123017', '044525225');
    }
}
