<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * Module boundaries, checked by PHPStan through phpat.
 */
final class ArchitectureTest
{
    public function test_domain_does_not_depend_on_outer_layers(): Rule
    {
        return PHPat::rule()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Requisites\Domain'),
                Selector::inNamespace('Voyanara\Rekvizit\Banking\Domain'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed\Domain'),
            )
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Banking\Application'),
                Selector::inNamespace('Voyanara\Rekvizit\Banking\Infrastructure'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed\Application'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed\Infrastructure'),
                Selector::inNamespace('Voyanara\Rekvizit\Laravel'),
                Selector::inNamespace('Voyanara\Rekvizit\Symfony'),
                Selector::inNamespace('Psr'),
                Selector::inNamespace('Illuminate'),
                Selector::inNamespace('Symfony'),
            );
    }

    public function test_application_does_not_depend_on_infrastructure_or_frameworks(): Rule
    {
        return PHPat::rule()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Banking\Application'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed\Application'),
            )
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Banking\Infrastructure'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed\Infrastructure'),
                Selector::inNamespace('Psr\Http'),
                Selector::inNamespace('Psr\SimpleCache'),
                Selector::inNamespace('Voyanara\Rekvizit\Laravel'),
                Selector::inNamespace('Voyanara\Rekvizit\Symfony'),
                Selector::inNamespace('Illuminate'),
                Selector::inNamespace('Symfony'),
            );
    }

    public function test_core_does_not_depend_on_frameworks(): Rule
    {
        return PHPat::rule()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Requisites'),
                Selector::inNamespace('Voyanara\Rekvizit\Banking'),
                Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed'),
            )
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Laravel'),
                Selector::inNamespace('Voyanara\Rekvizit\Symfony'),
                Selector::inNamespace('Illuminate'),
                Selector::inNamespace('Symfony'),
            );
    }

    /**
     * Modules talk only through public value objects: the self-employed check uses the Inn of Requisites
     * and knows nothing about banks; banks know nothing about it.
     */
    public function test_banking_does_not_know_self_employed(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\Banking'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed'));
    }

    public function test_self_employed_does_not_know_banking(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\SelfEmployed'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\Banking'));
    }

    public function test_laravel_bridge_does_not_depend_on_symfony_bridge(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\Laravel'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\Symfony'));
    }

    public function test_symfony_bridge_does_not_depend_on_laravel(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Voyanara\Rekvizit\Symfony'))
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Voyanara\Rekvizit\Laravel'),
                Selector::inNamespace('Illuminate'),
            );
    }
}
