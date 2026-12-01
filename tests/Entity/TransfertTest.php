<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Enum\TypeOeuvre;
use PHPUnit\Framework\TestCase;

final class TransfertTest extends TestCase
{
    private Site $centre;
    private Site $annexe;
    private Exemplaire $exemplaire;

    protected function setUp(): void
    {
        $this->centre = new Site('Centre', 'adr 1');
        $this->annexe = new Site('Annexe', 'adr 2');
        $this->exemplaire = new Exemplaire('EX-1', new Edition(new Oeuvre('X', TypeOeuvre::LIVRE)), $this->centre, '15.00');
    }

    public function testUnTransfertExigeDeuxSitesDifferents(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Transfert($this->exemplaire, $this->centre, $this->centre, MotifTransfert::RESERVATION, new \DateTimeImmutable());
    }

    public function testReceptionTermineLeTransfertUneSeuleFois(): void
    {
        $transfert = new Transfert($this->exemplaire, $this->centre, $this->annexe, MotifTransfert::RESERVATION, new \DateTimeImmutable('2026-12-01 09:00'));
        self::assertTrue($transfert->estEnCours());

        $transfert->enregistrerReception(new \DateTimeImmutable('2026-12-02 11:00'));
        self::assertFalse($transfert->estEnCours());

        $this->expectException(\LogicException::class);
        $transfert->enregistrerReception(new \DateTimeImmutable('2026-12-03'));
    }
}
