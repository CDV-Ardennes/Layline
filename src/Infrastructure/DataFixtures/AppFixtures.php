<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $admin = new User(new Email('admin@example.com'));
        $manager->persist($admin);

        $manager->flush();
    }
}
