<?php

namespace App\Domain\Vehicles;

use App\Models\Vehicle;
use Illuminate\Support\Str;

/**
 * The brands and models a vehicle is picked from. Taken from the open data of
 * the RDW (opendata.rdw.nl, voertuigsoort Personenauto and Bedrijfsauto, first
 * admitted from 2008 on), cleaned of engine and body variants, on 2026-12-15:
 * European brands first and complete, then the others that are common on
 * Dutch roads. Vans and pick-ups are included, campers and lorries' axle codes
 * are not.
 *
 * Brand and model are stored as text, not as a link to this list, so a
 * vehicle whose model is missing here is typed in as it is; what a customer
 * typed before is offered again next to the list (options()).
 */
final class VehicleCatalog
{
    /** @var array<string, array<int, string>> */
    public const EUROPEAN = [
        'Alfa Romeo' => ['147', '159', 'Brera', 'Giulia', 'Giulietta', 'Junior', 'MiTo', 'Spider', 'Stelvio', 'Tonale'],
        'Alpine' => ['A110', 'A290', 'A390'],
        'Aston Martin' => ['DB11', 'DB12', 'DBX', 'Vantage'],
        'Audi' => [
            'A1', 'A3', 'A4', 'A5', 'A6', 'A6 e-tron', 'A7', 'A8', 'e-tron', 'e-tron GT', 'Q2', 'Q3', 'Q4 e-tron', 'Q5',
            'Q6 e-tron', 'Q7', 'Q8', 'Q8 e-tron', 'R8', 'RS 3', 'RS 4', 'RS 6', 'S3', 'S4', 'SQ5', 'SQ7', 'TT',
        ],
        'Bentley' => ['Bentayga', 'Continental GT', 'Flying Spur'],
        'BMW' => [
            '1 Serie', '2 Serie', '2 Serie Active Tourer', '2 Serie Gran Tourer', '3 Serie', '4 Serie', '5 Serie',
            '6 Serie', '7 Serie', '8 Serie', 'i3', 'i4', 'i5', 'i7', 'iX', 'iX1', 'iX2', 'iX3', 'M2', 'M3', 'M4', 'M5',
            'X1', 'X2', 'X3', 'X4', 'X5', 'X6', 'X7', 'XM', 'Z4',
        ],
        'Citroën' => [
            'Berlingo', 'C1', 'C2', 'C3', 'C3 Aircross', 'C3 Picasso', 'C4', 'C4 Cactus', 'C4 Picasso', 'C4 SpaceTourer',
            'C4 X', 'C5', 'C5 Aircross', 'C5 X', 'C-Crosser', 'ë-Berlingo', 'ë-C3', 'ë-C4', 'ë-Jumper', 'ë-Jumpy', 'Jumper',
            'Jumpy', 'Nemo', 'SpaceTourer',
        ],
        'Cupra' => ['Ateca', 'Born', 'Formentor', 'Leon', 'Leon Sportstourer', 'Raval', 'Tavascan', 'Terramar'],
        'Dacia' => ['Bigster', 'Dokker', 'Duster', 'Jogger', 'Lodgy', 'Logan', 'Sandero', 'Spring'],
        'DAF' => ['CF', 'LF', 'XB', 'XD', 'XF', 'XG', 'XG+'],
        'DS' => ['DS 3', 'DS 4', 'DS 5', 'DS 7', 'DS 9', 'N°4', 'N°8'],
        'Ferrari' => ['296', '812', 'F8', 'Portofino', 'Purosangue', 'Roma', 'SF90'],
        'Fiat' => [
            '124 Spider', '500', '500e', '500L', '500X', '600', 'Bravo', 'Doblò', 'Ducato', 'E-Doblò', 'E-Ducato',
            'E-Scudo', 'Fiorino', 'Grande Panda', 'Panda', 'Punto', 'Qubo', 'Scudo', 'Sedici', 'Talento', 'Tipo', 'Ulysse',
        ],
        'Iveco' => ['Daily', 'eDaily', 'Eurocargo', 'S-Way'],
        'Jaguar' => ['E-Pace', 'F-Pace', 'F-Type', 'I-Pace', 'XE', 'XF', 'XJ'],
        'Lamborghini' => ['Huracán', 'Revuelto', 'Temerario', 'Urus'],
        'Lancia' => ['Delta', 'Musa', 'Ypsilon'],
        'Land Rover' => [
            'Defender', 'Discovery', 'Discovery Sport', 'Freelander', 'Range Rover', 'Range Rover Evoque',
            'Range Rover Sport', 'Range Rover Velar',
        ],
        'Lotus' => ['Eletre', 'Emeya', 'Emira'],
        'Lynk & Co' => ['01', '02', '08'],
        'MAN' => ['eTGE', 'TGE', 'TGL', 'TGM', 'TGS', 'TGX'],
        'Maserati' => ['Ghibli', 'GranTurismo', 'Grecale', 'Levante', 'MC20', 'Quattroporte'],
        'McLaren' => ['720S', '750S', 'Artura', 'GT'],
        'Mercedes-Benz' => [
            'A-Klasse', 'AMG GT', 'B-Klasse', 'C-Klasse', 'Citan', 'CLA', 'CLS', 'E-Klasse', 'eCitan', 'eSprinter',
            'eVito', 'EQA', 'EQB', 'EQC', 'EQE', 'EQS', 'EQV', 'G-Klasse', 'GLA', 'GLB', 'GLC', 'GLE', 'GLS', 'ML',
            'S-Klasse', 'SL', 'Sprinter', 'T-Klasse', 'V-Klasse', 'Vito', 'X-Klasse', 'Atego', 'Actros', 'Antos',
            'Arocs', 'Econic',
        ],
        'MINI' => ['Aceman', 'Cabrio', 'Clubman', 'Cooper', 'Countryman', 'Paceman', 'One'],
        'Opel' => [
            'Adam', 'Agila', 'Ampera', 'Ampera-e', 'Antara', 'Astra', 'Astra Sports Tourer', 'Cascada', 'Combo',
            'Combo-e', 'Corsa', 'Corsa-e', 'Crossland', 'Frontera', 'Grandland', 'Insignia', 'Karl', 'Meriva', 'Mokka',
            'Mokka-e', 'Movano', 'Movano-e', 'Vivaro', 'Vivaro-e', 'Zafira', 'Zafira Life',
        ],
        'Peugeot' => [
            '107', '108', '206', '207', '208', '308', '407', '408', '508', '2008', '3008', '4007', '5008', 'Bipper',
            'Boxer', 'e-208', 'e-2008', 'e-Boxer', 'e-Expert', 'e-Partner', 'e-Rifter', 'Expert', 'Partner', 'RCZ',
            'Rifter', 'Traveller',
        ],
        'Piaggio' => ['Porter'],
        'Polestar' => ['2', '3', '4'],
        'Porsche' => ['718 Boxster', '718 Cayman', '911', 'Cayenne', 'Macan', 'Panamera', 'Taycan'],
        'Renault' => [
            '4 E-Tech', '5 E-Tech', 'Arkana', 'Austral', 'Captur', 'Clio', 'Espace', 'Express', 'Kadjar', 'Kangoo',
            'Kangoo E-Tech', 'Koleos', 'Laguna', 'Master', 'Master E-Tech', 'Megane', 'Megane E-Tech', 'Modus', 'Rafale',
            'Scenic', 'Scenic E-Tech', 'Symbioz', 'Talisman', 'Trafic', 'Trafic E-Tech', 'Twingo', 'Twizy', 'Zoe',
        ],
        'Rolls-Royce' => ['Cullinan', 'Ghost', 'Phantom', 'Spectre'],
        'Saab' => ['9-3', '9-5'],
        'Scania' => ['G-serie', 'L-serie', 'P-serie', 'R-serie', 'S-serie'],
        'SEAT' => ['Alhambra', 'Altea', 'Arona', 'Ateca', 'Exeo', 'Ibiza', 'Leon', 'Leon Sportstourer', 'Mii', 'Tarraco', 'Toledo'],
        'Škoda' => [
            'Citigo', 'Elroq', 'Enyaq', 'Epiq', 'Fabia', 'Kamiq', 'Karoq', 'Kodiaq', 'Octavia', 'Rapid', 'Roomster',
            'Scala', 'Superb', 'Yeti',
        ],
        'Smart' => ['#1', '#3', '#5', 'ForFour', 'ForTwo'],
        'Volkswagen' => [
            'Amarok', 'Arteon', 'Beetle', 'Caddy', 'California', 'Caravelle', 'Crafter', 'e-Crafter', 'e-Golf', 'e-up!',
            'Golf', 'Golf Plus', 'Golf Sportsvan', 'Golf Variant', 'ID.3', 'ID.4', 'ID.5', 'ID.7', 'ID. Buzz',
            'ID. Buzz Cargo', 'ID. Polo', 'Jetta', 'Multivan', 'Passat', 'Polo', 'Scirocco', 'Sharan', 'T-Cross', 'T-Roc',
            'Taigo', 'Tayron', 'Tiguan', 'Touareg', 'Touran', 'Transporter', 'up!',
        ],
        'Volvo' => [
            'C30', 'C40', 'EC40', 'ES90', 'EX30', 'EX40', 'EX90', 'S40', 'S60', 'S80', 'S90', 'V40', 'V50', 'V60', 'V70',
            'V90', 'XC40', 'XC60', 'XC70', 'XC90', 'FE', 'FH', 'FL', 'FM',
        ],
    ];

    /** @var array<string, array<int, string>> */
    public const ELSEWHERE = [
        'BYD' => ['Atto 2', 'Atto 3', 'Dolphin', 'Dolphin Surf', 'Han', 'Seal', 'Seal 6', 'Seal U', 'Sealion 7', 'Tang'],
        'Ford' => [
            'B-Max', 'C-Max', 'Capri', 'E-Transit', 'E-Transit Custom', 'EcoSport', 'Explorer', 'Fiesta', 'Focus',
            'Galaxy', 'Grand C-Max', 'Ka', 'Kuga', 'Mondeo', 'Mustang', 'Mustang Mach-E', 'Puma', 'Ranger', 'S-Max',
            'Tourneo Connect', 'Tourneo Courier', 'Tourneo Custom', 'Transit', 'Transit Connect', 'Transit Courier',
            'Transit Custom',
        ],
        'Fuso' => ['Canter', 'eCanter'],
        'Honda' => ['Civic', 'CR-V', 'e', 'e:Ny1', 'HR-V', 'Insight', 'Jazz', 'ZR-V'],
        'Hyundai' => [
            'Bayon', 'i10', 'i20', 'i30', 'i40', 'Inster', 'Ioniq', 'Ioniq 5', 'Ioniq 6', 'Ioniq 9', 'ix20', 'ix35',
            'Kona', 'Nexo', 'Santa Fe', 'Staria', 'Tucson',
        ],
        'Isuzu' => ['D-Max'],
        'Jeep' => ['Avenger', 'Compass', 'Grand Cherokee', 'Renegade', 'Wrangler'],
        'Kia' => [
            'Carens', 'Ceed', 'EV2', 'EV3', 'EV4', 'EV5', 'EV6', 'EV9', 'Niro', 'Optima', 'Picanto', 'ProCeed', 'PV5',
            'Rio', 'Sorento', 'Soul', 'Sportage', 'Stonic', 'Venga', 'XCeed',
        ],
        'Leapmotor' => ['B05', 'B10', 'C10', 'T03'],
        'Lexus' => ['CT', 'ES', 'IS', 'LBX', 'NX', 'RX', 'RZ', 'UX'],
        'Maxus' => ['Deliver 9', 'eDeliver 3', 'eDeliver 5', 'eDeliver 7', 'eDeliver 9', 'eT90', 'T90'],
        'Mazda' => ['2', '3', '5', '6', 'CX-3', 'CX-30', 'CX-5', 'CX-6e', 'CX-60', 'CX-80', 'MX-30', 'MX-5'],
        'MG' => ['3', '4', '5', 'Cyberster', 'EHS', 'HS', 'Marvel R', 'S5', 'ZS'],
        'Mitsubishi' => ['ASX', 'Colt', 'Eclipse Cross', 'L200', 'Outlander', 'Space Star'],
        'Nissan' => [
            'Ariya', 'Interstar', 'Juke', 'Leaf', 'Micra', 'Navara', 'Note', 'NV200', 'e-NV200', 'NV300', 'NV400',
            'Primastar', 'Qashqai', 'Townstar', 'X-Trail',
        ],
        'Subaru' => ['Forester', 'Impreza', 'Outback', 'Solterra', 'XV'],
        'Suzuki' => ['Across', 'Alto', 'Baleno', 'Celerio', 'e Vitara', 'Ignis', 'Jimny', 'S-Cross', 'Swace', 'Swift', 'SX4', 'Vitara'],
        'Tesla' => ['Cybertruck', 'Model 3', 'Model S', 'Model X', 'Model Y'],
        'Toyota' => [
            'Auris', 'Avensis', 'Aygo', 'Aygo X', 'bZ4X', 'C-HR', 'Camry', 'Corolla', 'Corolla Cross', 'Hilux',
            'Land Cruiser', 'Mirai', 'Prius', 'Proace', 'Proace City', 'Proace Max', 'RAV4', 'Urban Cruiser', 'Verso',
            'Yaris', 'Yaris Cross',
        ],
        'XPeng' => ['G6', 'G9', 'P7'],
        'Zeekr' => ['001', '7X', 'X'],
    ];

    /**
     * Every brand with its models, alphabetically, and what this customer's
     * own vehicles say added where the list misses it.
     *
     * @return array<int, array{brand: string, models: array<int, string>}>
     */
    public static function options(): array
    {
        $catalog = self::EUROPEAN + self::ELSEWHERE;

        Vehicle::query()
            ->whereNotNull('brand')
            ->distinct()
            ->get(['brand', 'model'])
            ->each(function (Vehicle $vehicle) use (&$catalog) {
                $brand = self::knownBrand($vehicle->brand, $catalog) ?? $vehicle->brand;
                $models = $catalog[$brand] ?? [];

                if ($vehicle->model !== null && !in_array(mb_strtolower($vehicle->model), array_map('mb_strtolower', $models), true)) {
                    $models[] = $vehicle->model;
                }

                $catalog[$brand] = $models;
            });

        uksort($catalog, 'strnatcasecmp');

        return collect($catalog)
            ->map(fn (array $models, string $brand) => [
                'brand' => $brand,
                'models' => collect($models)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * A make and trade name as a register writes them, in the words of this
     * list: "MERCEDES-BENZ" is Mercedes-Benz, "ID.3 PRO 150 KW" is the ID.3 and
     * "ALFA GIULIETTA" the Giulietta. What the list does not know keeps the
     * register's words, without the capitals.
     *
     * @return array{brand: string|null, model: string|null}
     */
    public static function recognise(?string $brand, ?string $model): array
    {
        $catalog = self::EUROPEAN + self::ELSEWHERE;
        $known_brand = $brand === null ? null : self::longestPrefix(self::words($brand), array_keys($catalog));
        $trade_name = $model === null ? '' : self::withoutBrandWords(trim(Str::before($model, ';')), $brand, $known_brand);
        $model_words = self::words($trade_name);
        $known_model = $known_brand === null || $model_words === '' ? null : self::longestPrefix($model_words, $catalog[$known_brand]);

        return [
            'brand' => $known_brand ?? ($brand === null ? null : self::plain($brand)),
            'model' => $known_model ?? ($model_words === '' ? null : self::plain($trade_name)),
        ];
    }

    /** "Mercedes-Benz" and "MERCEDES BENZ" alike: lower case, plain letters, single spaces. */
    private static function words(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }

    /** @param  array<int, string>  $names */
    private static function longestPrefix(string $words, array $names): ?string
    {
        $found = null;

        foreach ($names as $name) {
            $candidate = self::words($name);

            $matches = $candidate !== '' && ($words === $candidate || str_starts_with($words, $candidate . ' '));

            if ($matches && ($found === null || strlen($candidate) > strlen(self::words($found)))) {
                $found = $name;
            }
        }

        return $found;
    }

    /** The register often repeats the make in the trade name: "TOYOTA YARIS", "LYNK & CO 01". */
    private static function withoutBrandWords(string $trade_name, ?string ...$brands): string
    {
        $brand_words = collect($brands)->filter()->flatMap(fn (string $brand) => explode(' ', self::words($brand)))->all();
        $parts = preg_split('/\s+/', $trade_name);

        while (count($parts) > 1 && in_array(self::words($parts[0]), [...$brand_words, ''], true)) {
            array_shift($parts);
        }

        return implode(' ', $parts);
    }

    private static function plain(string $text): string
    {
        return ucwords(Str::lower(trim($text)));
    }

    /** @param  array<string, array<int, string>>  $catalog */
    private static function knownBrand(string $brand, array $catalog): ?string
    {
        foreach (array_keys($catalog) as $known) {
            if (mb_strtolower($known) === mb_strtolower($brand)) {
                return $known;
            }
        }

        return null;
    }
}
