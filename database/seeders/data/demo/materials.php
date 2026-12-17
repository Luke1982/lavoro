<?php

/**
 * The demo material list: what a climate and installation company books on
 * its werkbonnen besides the machines themselves. Prices are excluding VAT,
 * indicative, as on a wholesaler's list.
 *
 * Per row: category, unit, code, name, description, price, cost price, and
 * stock as [in stock, minimum, maximum] -- null for a service, which is not
 * kept in stock. A material counted in metres, litres or kilograms can be
 * booked in parts; a material in the services category is a service.
 */
return [
    'units' => ['Stuk', 'Meter', 'Rol', 'Liter', 'Kilogram', 'Set', 'Doos', 'Uur'],

    'divisible_units' => ['Meter', 'Liter', 'Kilogram', 'Uur'],

    'service_category' => 'Arbeid en diensten',

    'categories' => [
        'Koudemiddel' => 'Snowflake',
        'Koelleiding en isolatie' => 'Waves',
        'Bevestiging' => 'Bolt',
        'Elektra' => 'Cable',
        'Condensafvoer' => 'Droplets',
        'Verwarming en cv' => 'Flame',
        'Filters' => 'Filter',
        'Verbruiksartikelen' => 'Package',
        'Arbeid en diensten' => 'Clock',
    ],

    'materials' => [
        ['Koudemiddel', 'Kilogram', 'KM-R32', 'Koudemiddel R32', 'Bijvullen per kilogram, uit cilinder 9 kg', 48.50, 29.00, [27, 9, 45]],
        ['Koudemiddel', 'Kilogram', 'KM-R410A', 'Koudemiddel R410A', 'Bijvullen per kilogram, uit cilinder 10 kg', 62.00, 38.50, [8, 10, 30]],
        ['Koudemiddel', 'Kilogram', 'KM-R290', 'Koudemiddel R290 (propaan)', 'Voor monoblock warmtepompen, cilinder 5 kg', 39.00, 22.50, [10, 5, 20]],
        ['Koudemiddel', 'Kilogram', 'KM-R449A', 'Koudemiddel R449A', 'Voor koeltechniek, cilinder 10 kg', 71.00, 44.00, [10, 5, 20]],

        ['Koelleiding en isolatie', 'Meter', 'KL-014', 'Koelleiding koper 1/4"', 'Zachtgegloeid, op rol van 25 m', 6.40, 3.75, [140, 50, 250]],
        ['Koelleiding en isolatie', 'Meter', 'KL-038', 'Koelleiding koper 3/8"', 'Zachtgegloeid, op rol van 25 m', 8.90, 5.20, [115, 50, 250]],
        ['Koelleiding en isolatie', 'Meter', 'KL-012', 'Koelleiding koper 1/2"', 'Zachtgegloeid, op rol van 25 m', 11.60, 6.80, [60, 25, 150]],
        ['Koelleiding en isolatie', 'Meter', 'KL-058', 'Koelleiding koper 5/8"', 'Zachtgegloeid, op rol van 25 m', 14.80, 8.70, [18, 25, 100]],
        ['Koelleiding en isolatie', 'Meter', 'IS-09', 'Isolatie Armaflex 9 mm', 'Voor koelleiding 1/4" en 3/8", UV-bestendig', 3.10, 1.65, [200, 50, 300]],
        ['Koelleiding en isolatie', 'Set', 'LS-5', 'Leidingset 1/4" - 3/8" 5 m', 'Geïsoleerd, met flensmoeren en communicatiekabel', 119.00, 72.00, [14, 5, 25]],
        ['Koelleiding en isolatie', 'Stuk', 'FM-038', 'Flensmoer 3/8"', 'Messing, kort model', 2.40, 1.10, [60, 20, 100]],

        ['Bevestiging', 'Set', 'BV-WC450', 'Wandconsole buitendeel 450 mm', 'Gepoedercoat staal, draagvermogen 140 kg', 64.00, 34.00, [12, 4, 20]],
        ['Bevestiging', 'Set', 'BV-TD4', 'Trillingsdempers rubber', 'Set van 4, voor console of vloeropstelling', 24.50, 11.80, [20, 8, 40]],
        ['Bevestiging', 'Stuk', 'BV-VS600', 'Vloersteun buitendeel 600 mm', 'Kunststof, UV-bestendig, per stuk', 39.00, 21.00, [6, 4, 16]],
        ['Bevestiging', 'Meter', 'BV-KG6045', 'Kabelgoot 60x45 mm wit', 'Afdekgoot voor koelleiding, per 2 m geleverd', 9.80, 5.10, [46, 20, 100]],
        ['Bevestiging', 'Doos', 'BV-PS100', 'Pluggen en schroeven 8 mm', 'Doos van 100', 14.50, 6.90, [9, 3, 15]],

        ['Elektra', 'Meter', 'EL-YMVK325', 'Kabel YMvK 3x2,5 mm²', 'Voeding buitendeel', 3.20, 1.70, [150, 50, 300]],
        ['Elektra', 'Meter', 'EL-COM415', 'Communicatiekabel 4x1,5 mm²', 'Tussen binnen- en buitendeel', 2.70, 1.40, [180, 50, 300]],
        ['Elektra', 'Stuk', 'EL-WS', 'Werkschakelaar 3-polig IP65', 'Bij het buitendeel', 32.00, 17.50, [11, 4, 20]],
        ['Elektra', 'Stuk', 'EL-AUT16', 'Installatieautomaat C16', 'Eén pool plus nul', 21.00, 10.80, [15, 5, 25]],
        ['Elektra', 'Stuk', 'EL-ALS', 'Aardlekschakelaar 40 A type A', 'Twee polen, 30 mA', 58.00, 31.00, [3, 3, 10]],

        ['Condensafvoer', 'Meter', 'CA-PVC32', 'PVC-buis 32 mm', 'Grijs, per 4 m geleverd', 4.60, 2.20, [64, 20, 120]],
        ['Condensafvoer', 'Meter', 'CA-SL16', 'Condensslang 16 mm', 'Flexibel, transparant', 2.90, 1.30, [75, 25, 150]],
        ['Condensafvoer', 'Stuk', 'CA-B32', 'PVC-bocht 32 mm 90°', 'Lijmmof', 1.80, 0.70, [80, 30, 150]],
        ['Condensafvoer', 'Stuk', 'CA-SIF', 'Droge sifon 32 mm', 'Met terugslagklep, geurdicht', 22.00, 11.50, [10, 5, 20]],

        ['Verwarming en cv', 'Liter', 'CV-INH', 'Inhibitor cv-water', 'Beschermt tegen corrosie en kalk', 18.50, 9.20, [22, 10, 40]],
        ['Verwarming en cv', 'Stuk', 'CV-MAN', 'Manometer 0-4 bar', 'Achteraansluiting 1/4"', 14.90, 6.80, [12, 5, 20]],
        ['Verwarming en cv', 'Stuk', 'CV-OV3', 'Overstortventiel 3 bar', 'Aansluiting 1/2"', 16.50, 7.90, [8, 5, 20]],
        ['Verwarming en cv', 'Stuk', 'CV-VF22', 'Magnetisch vuilfilter 22 mm', 'Onder de ketel, met afsluiters', 129.00, 74.00, [4, 3, 10]],
        ['Verwarming en cv', 'Stuk', 'CV-KK15', 'Knelkoppeling 15 mm recht', 'Messing', 3.20, 1.35, [70, 30, 150]],
        ['Verwarming en cv', 'Stuk', 'CV-AV', 'Automatische ontluchter 3/8"', 'Met terugslagklep', 12.50, 5.90, [9, 5, 20]],

        ['Filters', 'Set', 'FI-WTWG4', 'Filterset WTW G4/F7', 'Universeel, voor 350 m³/h-units', 39.00, 19.50, [18, 10, 40]],
        ['Filters', 'Stuk', 'FI-AC', 'Luchtfilter binnendeel', 'Wasbaar, op maat te knippen', 12.00, 4.80, [30, 10, 60]],
        ['Filters', 'Stuk', 'FI-ACT', 'Actief koolfilter binnendeel', 'Tegen geur, vervangen per jaar', 19.50, 8.40, [6, 10, 40]],

        ['Verbruiksartikelen', 'Liter', 'VB-REIN', 'Reinigingsmiddel verdamper', 'Schuimend, biologisch afbreekbaar', 14.00, 6.20, [15, 5, 30]],
        ['Verbruiksartikelen', 'Stuk', 'VB-LEK', 'Lekzoekspray 400 ml', 'Voor koel- en gasleidingen', 11.50, 5.40, [16, 6, 30]],
        ['Verbruiksartikelen', 'Stuk', 'VB-SOL', 'Hardsoldeerstaaf 2% zilver', 'Per staaf', 4.20, 2.10, [55, 20, 100]],
        ['Verbruiksartikelen', 'Stuk', 'VB-N2', 'Stikstofvulling 5 l', 'Voor afpersen, per vulling', 29.00, 16.00, [4, 2, 8]],
        ['Verbruiksartikelen', 'Rol', 'VB-PVC', 'Isolatietape PVC wit', 'Rol 25 m', 3.90, 1.60, [40, 15, 80]],
        ['Verbruiksartikelen', 'Rol', 'VB-TEF', 'Teflontape', 'Rol 12 m', 1.90, 0.70, [36, 15, 80]],

        ['Arbeid en diensten', 'Uur', 'AR-MON', 'Arbeid monteur', 'Per uur, op werkdagen', 69.50, 42.00, null],
        ['Arbeid en diensten', 'Uur', 'AR-KOEL', 'Arbeid koeltechnicus', 'Per uur, F-gassen gecertificeerd', 79.50, 48.00, null],
        ['Arbeid en diensten', 'Stuk', 'AR-VRK', 'Voorrijkosten', 'Per bezoek', 45.00, 0.00, null],
        ['Arbeid en diensten', 'Stuk', 'AR-VAC', 'Vacuümtrekken en afpersen', 'Per installatie, met meetrapport', 95.00, 0.00, null],
        ['Arbeid en diensten', 'Stuk', 'AR-IBS', 'Inbedrijfstelling', 'Per installatie, met uitleg aan de klant', 125.00, 0.00, null],
    ],
];
