<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreerAdministrateurCommandTest extends KernelTestCase
{
    public function testRefuseLeModeNonInteractifCarLeMotDePasseDoitEtreSaisi(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:create-admin'));

        $code = $tester->execute([], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('mode interactif', $tester->getDisplay());
    }
}
