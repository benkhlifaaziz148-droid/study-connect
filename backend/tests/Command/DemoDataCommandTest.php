<?php

namespace App\Tests\Command;

use App\Repository\EtudiantRepository;
use App\Repository\EvenementRepository;
use App\Repository\ParticipationRepository;
use App\Repository\GroupRepository;
use App\Repository\MembershipRepository;
use App\Repository\MessageRepository;
use App\Repository\RessourceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** app:demo-data creates the demo dataset on an empty database and is safe to run twice. */
final class DemoDataCommandTest extends KernelTestCase
{
    public function testCreatesDemoDataOnceAndIsIdempotent(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        (new SchemaTool($em))->dropSchema($metadata);
        (new SchemaTool($em))->createSchema($metadata);

        $tester = new CommandTester((new Application(self::$kernel))->find('app:demo-data'));

        self::assertSame(0, $tester->execute([]));
        $counts = fn () => [
            static::getContainer()->get(EtudiantRepository::class)->count([]),
            static::getContainer()->get(GroupRepository::class)->count([]),
            static::getContainer()->get(MembershipRepository::class)->count([]),
            static::getContainer()->get(MessageRepository::class)->count([]),
            static::getContainer()->get(RessourceRepository::class)->count([]),
            static::getContainer()->get(EvenementRepository::class)->count([]),
            static::getContainer()->get(ParticipationRepository::class)->count([]),
        ];
        self::assertSame([6, 5, 10, 7, 5, 6, 12], $counts(), 'students, groups, memberships (2+2+2+3+1), messages, ressources (3+1+1), events, participations (2+2+2+2+3+1)');
        $upcoming = array_filter(static::getContainer()->get(EvenementRepository::class)->findAll(), fn ($e) => !$e->isTermine());
        self::assertCount(6, $upcoming, 'Demo events are dated from today: always upcoming');

        $demo = static::getContainer()->get(EtudiantRepository::class)->findOneBy(['email' => 'demo@isetr.tn']);
        self::assertTrue(password_verify('Demo-Rades-2026!', $demo->getPassword()), 'Documented demo password works');
        self::assertStringStartsWith('/uploads/photos/', $demo->getPhoto());

        $full = static::getContainer()->get(GroupRepository::class)->findOneBy(['nom' => 'Data Mining et Power BI']);
        self::assertTrue($full->isFull(), 'One demo group is full (3/3) to show the "complet" status');

        // Second run: nothing duplicated.
        self::assertSame(0, $tester->execute([]));
        self::assertSame([6, 5, 10, 7, 5, 6, 12], $counts());
    }
}
