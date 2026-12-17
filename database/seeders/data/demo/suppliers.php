<?php

/**
 * The demo company's suppliers: wholesalers in and around the Betuwe.
 *
 * The businesses are invented; the towns are real. Every e-mail address and
 * website ends in .demo, which cannot exist. No IBAN, VAT or KvK number: an
 * invented one could still belong to somebody.
 *
 * 'brands' are the catalogue brands a supplier delivers, 'categories' the
 * material categories. A product or material gets every supplier that
 * delivers it; the first one listed here is its preferred supplier.
 * 'prefix' starts the supplier's own article numbers.
 */
return [
    [
        'name' => 'Koeltechniek Groothandel Rivierenland',
        'prefix' => 'KGR',
        'address' => 'Kellenseweg 14', 'postal_code' => '4004 JA', 'city' => 'Tiel',
        'phone' => '0344-633 120', 'email' => 'bestellen@kgrivierenland.demo', 'website' => 'https://www.kgrivierenland.demo',
        'contact_person' => 'Ruud Hendriks',
        'brands' => ['Daikin', 'Mitsubishi Electric', 'Toshiba', 'LG', 'Panasonic', 'Sauermann'],
        'categories' => ['Koudemiddel', 'Koelleiding en isolatie', 'Bevestiging', 'Condensafvoer'],
    ],
    [
        'name' => 'Installatiehuis Betuwe',
        'prefix' => 'IHB',
        'address' => 'Rijksstraatweg 41', 'postal_code' => '4191 SB', 'city' => 'Geldermalsen',
        'phone' => '0345-588 210', 'email' => 'verkoop@installatiehuisbetuwe.demo', 'website' => 'https://www.installatiehuisbetuwe.demo',
        'contact_person' => 'Esther de Jong',
        'brands' => ['Intergas', 'Remeha', 'Vaillant', 'Nefit Bosch', 'ATAG', 'Flamco', 'Ubbink', 'Itho Daalderop', 'Ariston', 'Atlantic'],
        'categories' => ['Verwarming en cv', 'Verbruiksartikelen', 'Elektra'],
    ],
    [
        'name' => 'Warmtepomp Centrale Midden',
        'prefix' => 'WCM',
        'address' => 'Pavijen-West 8', 'postal_code' => '4104 BG', 'city' => 'Culemborg',
        'phone' => '0345-760 455', 'email' => 'orders@warmtepompcentrale.demo', 'website' => 'https://www.warmtepompcentrale.demo',
        'contact_person' => 'Bart Willems',
        'brands' => ['NIBE', 'Bosch', 'Vaillant', 'Daikin', 'Mitsubishi Electric'],
        'categories' => ['Koudemiddel'],
    ],
    [
        'name' => 'Ventilatie Direct',
        'prefix' => 'VD',
        'address' => 'Meidoornkade 22', 'postal_code' => '3992 AE', 'city' => 'Houten',
        'phone' => '030-634 87 10', 'email' => 'info@ventilatiedirect.demo', 'website' => 'https://www.ventilatiedirect.demo',
        'contact_person' => 'Linda Smits',
        'brands' => ['Zehnder', 'Brink', 'Itho Daalderop'],
        'categories' => ['Filters'],
    ],
    [
        'name' => 'Zonnestroom Groothandel Utrecht',
        'prefix' => 'ZGU',
        'address' => 'Ravenswade 54', 'postal_code' => '3439 LD', 'city' => 'Nieuwegein',
        'phone' => '030-608 22 41', 'email' => 'bestellingen@zonnestroomutrecht.demo', 'website' => 'https://www.zonnestroomutrecht.demo',
        'contact_person' => 'Tim Bakker',
        'brands' => ['SMA', 'SolarEdge', 'LONGi', 'Jinko'],
        'categories' => [],
    ],
    [
        'name' => 'Van Dalen Koel- en Vriestechniek',
        'prefix' => 'VDK',
        'address' => 'Ambachtsweg 9', 'postal_code' => '5301 LW', 'city' => 'Zaltbommel',
        'phone' => '0418-571 902', 'email' => 'magazijn@vandalenkoeltechniek.demo', 'website' => 'https://www.vandalenkoeltechniek.demo',
        'contact_person' => 'Henk van Dalen',
        'brands' => ['Danfoss', 'Güntner'],
        'categories' => ['Koudemiddel', 'Koelleiding en isolatie'],
    ],
    [
        'name' => 'Elektrogroothandel De Linge',
        'prefix' => 'EDL',
        'address' => 'Lingedijk 3', 'postal_code' => '4142 LD', 'city' => 'Leerdam',
        'phone' => '0345-619 330', 'email' => 'balie@elektrodelinge.demo', 'website' => 'https://www.elektrodelinge.demo',
        'contact_person' => 'Sanne Mulder',
        'brands' => ['tado°', 'Honeywell', 'Google Nest'],
        'categories' => ['Elektra', 'Verbruiksartikelen'],
    ],
];
