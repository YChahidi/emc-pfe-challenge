<?php

declare(strict_types=1);

namespace App\Story\Data;

/** Listes servant à générer des données fictives mais crédibles pour Agadir. */
final class Vocabulaire
{
    public const PRENOMS = [
        'Youssef', 'Fatima Zahra', 'Amine', 'Salma', 'Hamza', 'Khadija', 'Omar', 'Imane', 'Mehdi', 'Sara',
        'Ayoub', 'Meryem', 'Anas', 'Hiba', 'Zakaria', 'Nour', 'Ilyas', 'Yasmine', 'Reda', 'Kenza',
        'Achraf', 'Ghita', 'Soufiane', 'Houda', 'Hassan', 'Naima', 'Brahim', 'Aicha', 'Lahcen', 'Malika',
        'Mbarek', 'Itto', 'Said', 'Rachida', 'Abdellah', 'Latifa', 'Hicham', 'Siham', 'Karim', 'Loubna',
        'Adam', 'Lina', 'Rayan', 'Inès', 'Othmane', 'Chaimae', 'Taha', 'Wiam', 'Mohamed', 'Asmae',
    ];

    public const NOMS = [
        'Alaoui', 'Benali', 'El Idrissi', 'Bennani', 'Amrani', 'Tazi', 'Berrada', 'Ouzzine', 'Aït Taleb', 'Aït Ouahmane',
        'Boutaleb', 'Oubaha', 'Id Belkacem', 'Ennaciri', 'Chraibi', 'El Fassi', 'Lahlou', 'Ouali', 'Hajji', 'Bouzid',
        'Aït Lahcen', 'Oukassou', 'Bakkali', 'Azizi', 'Elkhatib', 'Moussaoui', 'Naciri', 'Ouhammou', 'Bouhaddou', 'Akkouh',
        'Amzil', 'Boulaich', 'El Mansouri', 'Fikri', 'Ghazi', 'Jabri', 'Kabbaj', 'Lamrani', 'Mernissi', 'Ouaziz',
        'Raji', 'Sbai', 'Tahiri', 'Zerouali', 'Ait Baha', 'Imouzzer', 'Agourram', 'Assou', 'Bihi', 'Outaleb',
    ];

    public const EDITEURS = [
        'Le Fennec', 'La Croisée des Chemins', 'Marsam', 'Afrique Orient', 'Éditions Toubkal', 'Yomad', 'Éditions Sirocco',
        'Gallimard', 'Seuil', 'Actes Sud', 'Albin Michel', 'Le Livre de Poche', 'Folio', 'Pocket', "J'ai lu", 'Points',
    ];

    public const EDITEURS_BD = ['Dargaud', 'Dupuis', 'Casterman', 'Glénat', 'Delcourt', 'Le Lombard', 'Futuropolis'];

    public const SUJETS = [
        'Le vent', 'La mémoire', 'Les jardins', 'Le silence', 'La dernière caravane', "L'oasis", 'Les enfants', 'La promesse',
        'Le secret', 'La maison bleue', "L'exil", 'Le retour', 'Les voix', 'La lumière', 'Le marchand', 'La source',
        'Les étoiles', "L'arganier", 'Le phare', 'La route', 'Le pêcheur', 'Les murs', 'La fille du potier', 'Le gardien',
    ];

    public const COMPLEMENTS = [
        "de l'Atlas", 'du Souss', "d'Agadir", 'de Taroudant', 'de la médina', 'du désert', "de l'océan", 'de Tiznit',
        "d'Essaouira", "de l'Anti-Atlas", "d'autrefois", 'du sud', 'de minuit', 'de la kasbah', 'du port', "d'hiver",
        'sous la pluie', 'sans nom', 'des sables', 'de Marrakech',
    ];

    public const SERIES_BD = [
        'Les Aventures de Moha', 'Taliouine', 'Les Gardiens du Souss', 'Inspecteur Amzil', 'Chroniques de Talborjt', 'Nora et le dragon de sable',
    ];
}
