<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StatistiquesPageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaPageDesStatistiquesAvecLesDonneesDeDemo(): void
    {
        $client = self::createClient();
        AppStory::load();
        $client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'biblio@demo.ma']));

        $crawler = $client->request('GET', '/statistiques');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '#titre-type + .tableau tbody tr');
        self::assertSelectorCount(2, '#titre-site + .tableau tbody tr');
        self::assertSelectorCount(10, '#titre-top + ol li');
        self::assertGreaterThan(0, $crawler->filter('#titre-jamais ~ ul li')->count());

        // submitForm() envoie en POST par défaut : le formulaire est en GET.
        $client->submitForm('Afficher', ['du' => '2026-12-31', 'au' => '2026-01-01'], 'GET');
        self::assertSelectorTextContains('.alerte--erreur', 'les deux dates ont été inversées');
        self::assertSelectorTextContains('body', 'Du 01/01/2026 au 31/12/2026');
    }
}
