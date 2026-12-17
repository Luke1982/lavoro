<?php

use App\Enums\ProductAttributeValueTypes as ValueType;

/**
 * The demo catalogue: a product type tree for a climate and installation
 * company, and real products on every leaf of it.
 *
 * Model names and indicative prices are the manufacturers' own, as they appear
 * in any wholesaler's price list; prices are excluding VAT. 'art' names the
 * drawing ProductArt makes for the type, 'checks' the checklist from
 * checklists.php a mechanic fills in for it. A product row may end in false:
 * it is counted, not registered on serial number.
 *
 * 'parts' builds the product trees: per top product what goes in it, and what
 * goes in those parts in turn. 'attributes' are the kenmerken per product
 * type, and 'attribute_values' what a product reads for them.
 */
return [
    'brands' => [
        'Daikin' => ['accent' => '#0097E0', 'serial' => 'J'],
        'Mitsubishi Electric' => ['accent' => '#E60012', 'serial' => '4'],
        'Toshiba' => ['accent' => '#D62027', 'serial' => 'T'],
        'LG' => ['accent' => '#A50034', 'serial' => '0'],
        'Panasonic' => ['accent' => '#0049AB', 'serial' => 'P'],
        'Vaillant' => ['accent' => '#00917A', 'serial' => '21'],
        'Intergas' => ['accent' => '#D0021B', 'serial' => 'IG'],
        'Remeha' => ['accent' => '#E2001A', 'serial' => 'R'],
        'Nefit Bosch' => ['accent' => '#C8102E', 'serial' => '7'],
        'Bosch' => ['accent' => '#E20015', 'serial' => '8'],
        'ATAG' => ['accent' => '#1E3A8A', 'serial' => 'A'],
        'NIBE' => ['accent' => '#003B5C', 'serial' => '06'],
        'Itho Daalderop' => ['accent' => '#0072BC', 'serial' => 'ID'],
        'Zehnder' => ['accent' => '#E4002B', 'serial' => 'Z'],
        'Brink' => ['accent' => '#0061A8', 'serial' => 'B'],
        'Atlantic' => ['accent' => '#0055A4', 'serial' => 'AT'],
        'Ariston' => ['accent' => '#003DA5', 'serial' => 'AR'],
        'tado°' => ['accent' => '#FF7A00', 'serial' => 'RU'],
        'Honeywell' => ['accent' => '#E4002B', 'serial' => 'H'],
        'Google Nest' => ['accent' => '#4285F4', 'serial' => '09'],
        'SMA' => ['accent' => '#CC0000', 'serial' => '30'],
        'SolarEdge' => ['accent' => '#E31B23', 'serial' => '7E'],
        'LONGi' => ['accent' => '#E1251B', 'serial' => 'LR'],
        'Jinko' => ['accent' => '#1D4E89', 'serial' => 'JK'],
        'Danfoss' => ['accent' => '#E2000F', 'serial' => 'DF'],
        'Güntner' => ['accent' => '#004B87', 'serial' => 'GU'],
        'Sauermann' => ['accent' => '#E30613', 'serial' => 'SA'],
        'Flamco' => ['accent' => '#E4032E', 'serial' => 'FL'],
        'Ubbink' => ['accent' => '#00A3E0', 'serial' => 'UB'],
    ],

    'types' => [
        'Airconditioning' => ['certificate_days' => 365, 'children' => [
            'Single split' => ['children' => [
                'Binnendeel wandmodel' => ['art' => 'wall', 'checks' => 'airco_indoor'],
                'Binnendeel cassette' => ['art' => 'cassette', 'checks' => 'airco_indoor'],
                'Binnendeel vloermodel' => ['art' => 'console', 'checks' => 'airco_indoor'],
                'Buitendeel single split' => ['art' => 'outdoor', 'checks' => 'airco_outdoor'],
            ]],
            'Multi split' => ['children' => [
                'Binnendeel multi split' => ['art' => 'wall', 'checks' => 'airco_indoor'],
                'Buitendeel multi split' => ['art' => 'outdoor_multi', 'checks' => 'airco_outdoor'],
            ]],
            'VRF-systemen' => ['children' => [
                'Buitendeel VRF' => ['art' => 'outdoor_large', 'checks' => 'airco_outdoor'],
                'Binnendeel kanaalmodel' => ['art' => 'ducted', 'checks' => 'airco_indoor'],
            ]],
        ]],
        'Warmtepompen' => ['certificate_days' => 365, 'children' => [
            'Lucht-water warmtepomp' => ['children' => [
                'Monoblock warmtepomp' => ['art' => 'heatpump', 'checks' => 'heatpump'],
                'Split warmtepomp buitendeel' => ['art' => 'outdoor', 'checks' => 'heatpump'],
                'Hydrobox binnenunit' => ['art' => 'hydrobox', 'checks' => 'heatpump'],
            ]],
            'Hybride warmtepomp' => ['art' => 'heatpump', 'checks' => 'heatpump'],
            'Bodem-water warmtepomp' => ['art' => 'cabinet', 'checks' => 'heatpump'],
            'Warmtepompboiler' => ['art' => 'cylinder', 'checks' => 'water'],
        ]],
        'Verwarming' => ['certificate_days' => 365, 'children' => [
            'CV-ketel' => ['art' => 'boiler', 'checks' => 'boiler'],
            'Buffervat' => ['art' => 'cylinder', 'checks' => 'water'],
        ]],
        'Ventilatie' => ['certificate_days' => 730, 'children' => [
            'WTW-unit' => ['art' => 'hru', 'checks' => 'ventilation'],
            'Mechanische ventilatiebox' => ['art' => 'mvbox', 'checks' => 'ventilation'],
        ]],
        'Warm tapwater' => ['children' => [
            'Elektrische boiler' => ['art' => 'cylinder', 'checks' => 'water'],
        ]],
        'Regeltechniek' => ['children' => [
            'Thermostaat' => ['art' => 'thermostat', 'checks' => 'general'],
        ]],
        'Zonne-energie' => ['children' => [
            'Omvormer' => ['art' => 'inverter', 'checks' => 'general'],
            'Zonnepaneel' => ['art' => 'panel', 'checks' => 'general'],
        ]],
        'Koeltechniek' => ['certificate_days' => 365, 'children' => [
            'Condensing unit' => ['art' => 'outdoor', 'checks' => 'airco_outdoor'],
            'Koelcelverdamper' => ['art' => 'evaporator', 'checks' => 'cooling'],
        ]],
        'Onderdelen en toebehoren' => ['children' => [
            'Bediening' => ['art' => 'thermostat', 'checks' => 'general'],
            'Communicatiemodule' => ['art' => 'inverter', 'checks' => 'general'],
            'Condenspomp' => ['art' => 'mvbox', 'checks' => 'general'],
            'Expansievat' => ['art' => 'cylinder', 'checks' => 'general'],
            'Power optimizer' => ['art' => 'inverter', 'checks' => 'general'],
            'Energiemeter' => ['art' => 'inverter', 'checks' => 'general'],
            'Rookgasafvoer' => ['art' => 'cabinet', 'checks' => 'general'],
            'Filter' => ['art' => 'hru', 'checks' => 'general'],
            'Ventilator' => ['art' => 'mvbox', 'checks' => 'general'],
        ]],
    ],

    'products' => [
        ['Binnendeel wandmodel', 'Daikin', 'Perfera FTXM25R', '2,5 kW koelen / 3,4 kW verwarmen · R32 · A+++', 689, 452, '5 jaar'],
        ['Binnendeel wandmodel', 'Daikin', 'Emura FTXJ25AW', '2,5 kW · designmodel mat wit · Onecta-app', 1045, 690, '5 jaar'],
        ['Binnendeel wandmodel', 'Mitsubishi Electric', 'MSZ-LN25VG', 'Diamond · 2,5 kW · R32 · dubbele plasma-filter', 959, 630, '5 jaar'],
        ['Binnendeel wandmodel', 'Mitsubishi Electric', 'MSZ-AP35VG', '3,5 kW koelen / 4,0 kW verwarmen · R32', 685, 450, '5 jaar'],
        ['Binnendeel wandmodel', 'Toshiba', 'Haori RAS-B10N4KVRG-E', '2,5 kW · textiel front · R32', 799, 525, '5 jaar'],
        ['Binnendeel wandmodel', 'LG', 'ArtCool AC09BK', '2,5 kW · spiegelfront · R32', 719, 470, '5 jaar'],
        ['Binnendeel wandmodel', 'Panasonic', 'Etherea CS-Z25ZKEW', '2,5 kW · nanoe X · R32', 745, 490, '5 jaar'],

        ['Binnendeel cassette', 'Daikin', 'FCAG35B', '3,4 kW · 4-weg rondom uitblaas · 840x840', 1165, 765, '3 jaar'],
        ['Binnendeel cassette', 'Mitsubishi Electric', 'SLZ-M35FA', '3,5 kW · 600x600 · past in systeemplafond', 1090, 715, '3 jaar'],

        ['Binnendeel vloermodel', 'Daikin', 'Perfera FVXM35A', '3,5 kW vloermodel · stille nachtstand', 1195, 785, '5 jaar'],
        ['Binnendeel vloermodel', 'Mitsubishi Electric', 'MFZ-KT35VG', '3,5 kW · onder- en bovenuitblaas', 1149, 755, '5 jaar'],

        ['Buitendeel single split', 'Daikin', 'RXM25R', '2,5 kW · R32 · -25 °C verwarmen', 815, 535, '5 jaar'],
        ['Buitendeel single split', 'Mitsubishi Electric', 'MUZ-LN25VG', '2,5 kW · R32 · A+++', 965, 635, '5 jaar'],
        ['Buitendeel single split', 'Toshiba', 'RAS-10J2AVSG-E1', '2,5 kW · R32', 695, 455, '5 jaar'],
        ['Buitendeel single split', 'LG', 'AC09BK.UL2', '2,5 kW · R32', 689, 450, '5 jaar'],
        ['Buitendeel single split', 'Panasonic', 'CU-Z25ZKE', '2,5 kW · R32', 725, 475, '5 jaar'],

        ['Binnendeel multi split', 'Daikin', 'Perfera CTXM15R', '1,5 kW · alleen voor multi split', 545, 360, '5 jaar'],
        ['Binnendeel multi split', 'Mitsubishi Electric', 'MSZ-AP20VG', '2,0 kW · multi split', 555, 365, '5 jaar'],

        ['Buitendeel multi split', 'Daikin', '2MXM50A', '5,0 kW · 2 aansluitingen · R32', 1545, 1015, '5 jaar'],
        ['Buitendeel multi split', 'Daikin', '3MXM52A', '5,2 kW · 3 aansluitingen · R32', 1895, 1245, '5 jaar'],
        ['Buitendeel multi split', 'Daikin', '4MXM80A', '8,0 kW · 4 aansluitingen · R32', 2690, 1765, '5 jaar'],
        ['Buitendeel multi split', 'Mitsubishi Electric', 'MXZ-3F54VF', '5,4 kW · 3 aansluitingen · R32', 1985, 1300, '5 jaar'],

        ['Buitendeel VRF', 'Daikin', 'VRV 5 RXYA8A', '22,4 kW · warmtepomp · R32', 9850, 6450, '3 jaar'],
        ['Buitendeel VRF', 'Mitsubishi Electric', 'City Multi PUMY-SP112VKM', '12,5 kW · tot 9 binnendelen', 6390, 4190, '3 jaar'],

        ['Binnendeel kanaalmodel', 'Daikin', 'FXSA50A', '5,6 kW · kanaalmodel voor VRV', 1540, 1010, '3 jaar'],
        ['Binnendeel kanaalmodel', 'Mitsubishi Electric', 'PEFY-P40VMA-E', '4,5 kW · kanaalmodel City Multi', 1395, 915, '3 jaar'],

        ['Monoblock warmtepomp', 'Vaillant', 'aroTHERM plus VWL 75/6 A', '7 kW · R290 · aanvoer tot 75 °C', 8950, 5870, '5 jaar'],
        ['Monoblock warmtepomp', 'Daikin', 'Altherma 3 M EBLA08E3V3', '8 kW · R32 monoblock', 7690, 5040, '5 jaar'],
        ['Monoblock warmtepomp', 'LG', 'Therma V HM091MR.U44', '9 kW · R32 monoblock', 6490, 4250, '5 jaar'],
        ['Monoblock warmtepomp', 'Bosch', 'Compress 7400i AW 7', '7 kW · R290 · stil ontwerp', 8490, 5560, '5 jaar'],

        ['Split warmtepomp buitendeel', 'Mitsubishi Electric', 'Ecodan PUZ-WM85VAA', '8,5 kW · R32 · split', 5390, 3530, '5 jaar'],

        ['Hydrobox binnenunit', 'Mitsubishi Electric', 'Ecodan ERST20D-VM2D', 'Binnenunit met 200 l tapwaterboiler', 4290, 2810, '5 jaar'],
        ['Hydrobox binnenunit', 'Daikin', 'Altherma 3 R EHVH08S23E6V', 'Binnenunit met 230 l boiler', 4190, 2745, '5 jaar'],

        ['Hybride warmtepomp', 'Intergas', 'Xtend', '5 kW hybride · werkt samen met Intergas-ketel', 4495, 2945, '5 jaar'],
        ['Hybride warmtepomp', 'Remeha', 'Elga Ace 4 kW', '4 kW hybride · R32', 3995, 2615, '5 jaar'],

        ['Bodem-water warmtepomp', 'Itho Daalderop', 'WPU 5G', '6 kW bodemwarmtepomp · met boiler', 11950, 7830, '5 jaar'],
        ['Bodem-water warmtepomp', 'NIBE', 'S1255-6', '6 kW · geïntegreerde boiler 180 l', 12450, 8160, '5 jaar'],

        ['Warmtepompboiler', 'Atlantic', 'Explorer V4 270 l', 'Warmtepompboiler 270 l · COP 3,3', 2690, 1760, '5 jaar'],
        ['Warmtepompboiler', 'Ariston', 'Nuos Evo A+ 110', 'Warmtepompboiler 110 l · wandmodel', 1790, 1170, '5 jaar'],

        ['CV-ketel', 'Intergas', 'Xtreme 36', 'HR-combiketel · CW5 · 92% warmwaterrendement', 1895, 1240, '10 jaar warmtewisselaar'],
        ['CV-ketel', 'Remeha', 'Tzerra Ace 28c', 'HR-combiketel · CW4 · compact', 1745, 1145, '10 jaar warmtewisselaar'],
        ['CV-ketel', 'Vaillant', 'ecoTEC plus VHR 30-36/5-5', 'HR-combiketel · CW5', 1985, 1300, '10 jaar warmtewisselaar'],
        ['CV-ketel', 'Nefit Bosch', 'ProLine NxT 28', 'HR-combiketel · CW4', 1690, 1110, '5 jaar'],
        ['CV-ketel', 'ATAG', 'i36C', 'HR-combiketel · CW5 · 15 jaar garantie warmtewisselaar', 1920, 1260, '15 jaar warmtewisselaar'],

        ['Buffervat', 'Vaillant', 'allSTOR VPS 300/3-5', 'Buffervat 300 l · voor warmtepomp', 1590, 1040, '2 jaar'],

        ['WTW-unit', 'Zehnder', 'ComfoAir Q350', '350 m³/h · 96% rendement · ComfoConnect', 3290, 2155, '5 jaar'],
        ['WTW-unit', 'Brink', 'Flair 325', '325 m³/h · bypass · Brink Home', 2890, 1895, '5 jaar'],
        ['WTW-unit', 'Itho Daalderop', 'HRU ECO 350', '350 m³/h · RFT-bediening', 2450, 1605, '5 jaar'],

        ['Mechanische ventilatiebox', 'Itho Daalderop', 'CVE-S ECO RFT', 'Energiezuinige MV-box · vochtsensor', 385, 255, '5 jaar'],
        ['Mechanische ventilatiebox', 'Zehnder', 'ComfoFan S', 'MV-box · 3 standen', 345, 225, '2 jaar'],

        ['Elektrische boiler', 'Itho Daalderop', 'Mono-plus 80 l', 'Elektrische boiler 80 l · 2,2 kW', 649, 425, '5 jaar ketel'],
        ['Elektrische boiler', 'Ariston', 'Velis Evo 80', 'Elektrische boiler 80 l · plat model', 589, 385, '5 jaar ketel'],

        ['Thermostaat', 'tado°', 'Slimme Thermostaat X', 'Slimme thermostaat · OpenTherm · app', 179, 118, '2 jaar'],
        ['Thermostaat', 'Honeywell', 'Lyric T6', 'Slimme thermostaat · geofencing', 199, 130, '2 jaar'],
        ['Thermostaat', 'Google Nest', 'Learning Thermostat', 'Zelflerende thermostaat', 249, 163, '2 jaar'],
        ['Thermostaat', 'Remeha', 'eTwist', 'Slimme thermostaat voor Remeha-ketels', 219, 143, '2 jaar'],

        ['Omvormer', 'SMA', 'Sunny Boy 5.0', '5 kW · 2 MPP-trackers · SMA Energy-app', 1390, 910, '5 jaar'],
        ['Omvormer', 'SolarEdge', 'SE5K-RWS', '5 kW · met power optimizers', 1590, 1040, '12 jaar'],

        ['Zonnepaneel', 'LONGi', 'Hi-MO 6 430 Wp', 'Monokristallijn · full black', 159, 104, '15 jaar product'],
        ['Zonnepaneel', 'Jinko', 'Tiger Neo 435 Wp', 'N-type · full black', 165, 108, '15 jaar product'],

        ['Condensing unit', 'Danfoss', 'Optyma Plus OP-LPHM018', 'Condensing unit voor koelcel · R449A', 2890, 1895, '2 jaar'],
        ['Koelcelverdamper', 'Güntner', 'S-GACC RX 040.1', 'Plafondverdamper koelcel · 2 ventilatoren', 1190, 780, '2 jaar'],

        ['Bediening', 'Daikin', 'ARC466A67', 'Infrarood afstandsbediening · Perfera', 49, 32, '2 jaar', false],
        ['Bediening', 'Zehnder', 'ComfoSense C 67', 'Bedieningspaneel ComfoAir Q · touchscreen', 189, 124, '2 jaar', false],
        ['Bediening', 'Danfoss', 'AK-CC 550A', 'Koelcelregelaar · ontdooiing en ventilatoren', 465, 305, '2 jaar'],
        ['Communicatiemodule', 'Daikin', 'BRP069C47', 'Wifi-adapter · Onecta-app', 119, 78, '2 jaar'],
        ['Communicatiemodule', 'Mitsubishi Electric', 'MAC-577IF2-E', 'Wifi-interface · MELCloud', 129, 84, '2 jaar'],
        ['Communicatiemodule', 'Zehnder', 'ComfoConnect LAN C', 'Netwerkkoppeling ComfoAir Q · app', 239, 157, '2 jaar'],
        ['Condenspomp', 'Sauermann', 'Si-30', 'Mini-condenspomp · tot 15 l/h · in de goot', 165, 108, '2 jaar'],
        ['Expansievat', 'Flamco', 'Flexcon R 12', 'Expansievat 12 l · 1,5 bar voordruk', 59, 39, '2 jaar', false],
        ['Power optimizer', 'SolarEdge', 'S440', 'Power optimizer per paneel · tot 440 W', 52, 34, '25 jaar'],
        ['Energiemeter', 'SolarEdge', 'SE-MTR-3Y-400V-A', 'Driefasen-energiemeter · Modbus', 245, 160, '5 jaar'],
        ['Rookgasafvoer', 'Ubbink', 'Rolux 80/125', 'Concentrische dakdoorvoer · zwart', 189, 124, '10 jaar', false],
        ['Filter', 'Zehnder', 'ComfoFilter ISO ePM1 Q350', 'Filterset fijnstof · ePM1 70%', 69, 45, 'geen', false],
        ['Ventilator', 'Güntner', 'EC-ventilator 350', 'Vervangingsventilator S-GACC · EC-motor', 245, 160, '2 jaar'],
    ],

    'relations' => ['Binnendeel', 'Onderdeel', 'Toebehoren'],

    /** top product => [part, relation, quantity ('vrij' for a free number), required, its own parts] */
    'parts' => [
        'Daikin 3MXM52A' => [
            ['Daikin Perfera CTXM15R', 'Binnendeel', 'vrij', true, [
                ['Daikin ARC466A67', 'Onderdeel', 1, true],
                ['Daikin BRP069C47', 'Toebehoren', 1, false],
                ['Sauermann Si-30', 'Toebehoren', 1, false],
            ]],
        ],
        'Daikin 2MXM50A' => [
            ['Daikin Perfera CTXM15R', 'Binnendeel', 'vrij', true],
        ],
        'Mitsubishi Electric MXZ-3F54VF' => [
            ['Mitsubishi Electric MSZ-AP20VG', 'Binnendeel', 'vrij', true, [
                ['Mitsubishi Electric MAC-577IF2-E', 'Toebehoren', 1, false],
                ['Sauermann Si-30', 'Toebehoren', 1, false],
            ]],
        ],
        'Mitsubishi Electric Ecodan PUZ-WM85VAA' => [
            ['Mitsubishi Electric Ecodan ERST20D-VM2D', 'Binnendeel', 1, true, [
                ['Flamco Flexcon R 12', 'Onderdeel', 1, true],
                ['Mitsubishi Electric MAC-577IF2-E', 'Toebehoren', 1, false],
            ]],
            ['Honeywell Lyric T6', 'Toebehoren', 1, false],
        ],
        'Intergas Xtreme 36' => [
            ['Ubbink Rolux 80/125', 'Onderdeel', 1, true],
            ['Intergas Xtend', 'Toebehoren', 1, false, [
                ['Flamco Flexcon R 12', 'Onderdeel', 1, true],
            ]],
            ['tado° Slimme Thermostaat X', 'Toebehoren', 1, false],
        ],
        'SolarEdge SE5K-RWS' => [
            ['Jinko Tiger Neo 435 Wp', 'Onderdeel', 'vrij', true, [
                ['SolarEdge S440', 'Onderdeel', 1, true],
            ]],
            ['SolarEdge SE-MTR-3Y-400V-A', 'Toebehoren', 1, false],
        ],
        'Zehnder ComfoAir Q350' => [
            ['Zehnder ComfoSense C 67', 'Onderdeel', 1, true],
            ['Zehnder ComfoFilter ISO ePM1 Q350', 'Onderdeel', 2, true],
            ['Zehnder ComfoConnect LAN C', 'Toebehoren', 1, false],
        ],
        'Danfoss Optyma Plus OP-LPHM018' => [
            ['Güntner S-GACC RX 040.1', 'Onderdeel', 1, true, [
                ['Güntner EC-ventilator 350', 'Onderdeel', 2, true],
            ]],
            ['Danfoss AK-CC 550A', 'Onderdeel', 1, true],
        ],
    ],

    /** kenmerk => what it is and the product types that have it */
    'attributes' => [
        'Koelvermogen' => [ValueType::number, 'kW', true, ['Binnendeel wandmodel', 'Binnendeel cassette', 'Binnendeel vloermodel', 'Buitendeel single split', 'Binnendeel multi split', 'Buitendeel multi split', 'Buitendeel VRF', 'Binnendeel kanaalmodel', 'Condensing unit']],
        'Verwarmingsvermogen' => [ValueType::number, 'kW', true, ['Binnendeel wandmodel', 'Buitendeel single split', 'Buitendeel multi split', 'Monoblock warmtepomp', 'Split warmtepomp buitendeel', 'Hybride warmtepomp', 'Bodem-water warmtepomp', 'CV-ketel']],
        'Koudemiddel' => [ValueType::text, null, true, ['Binnendeel wandmodel', 'Buitendeel single split', 'Buitendeel multi split', 'Buitendeel VRF', 'Monoblock warmtepomp', 'Split warmtepomp buitendeel', 'Hybride warmtepomp', 'Condensing unit']],
        'Energielabel' => [ValueType::text, null, true, ['Binnendeel wandmodel', 'Buitendeel single split', 'Buitendeel multi split', 'Monoblock warmtepomp', 'Warmtepompboiler', 'CV-ketel', 'WTW-unit']],
        'Geluidsniveau' => [ValueType::number, 'dB(A)', false, ['Binnendeel wandmodel', 'Buitendeel single split', 'Buitendeel multi split', 'Monoblock warmtepomp', 'WTW-unit']],
        'Inhoud' => [ValueType::number, 'l', true, ['Buffervat', 'Warmtepompboiler', 'Elektrische boiler', 'Hydrobox binnenunit', 'Expansievat']],
        'Luchtdebiet' => [ValueType::number, 'm³/h', true, ['WTW-unit', 'Mechanische ventilatiebox']],
        'Piekvermogen' => [ValueType::number, 'Wp', true, ['Zonnepaneel']],
        'Nominaal vermogen' => [ValueType::number, 'kW', true, ['Omvormer']],
        'CW-klasse' => [ValueType::text, null, true, ['CV-ketel']],
        'Kleur' => [ValueType::text, null, false, ['Binnendeel wandmodel', 'Thermostaat', 'Zonnepaneel']],
    ],

    'attribute_values' => [
        'Daikin Perfera FTXM25R' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.4, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 19, 'Kleur' => 'Wit'],
        'Daikin Emura FTXJ25AW' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.2, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 19, 'Kleur' => 'Wit'],
        'Mitsubishi Electric MSZ-LN25VG' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.2, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 19, 'Kleur' => 'Zilver'],
        'Mitsubishi Electric MSZ-AP35VG' => ['Koelvermogen' => 3.5, 'Verwarmingsvermogen' => 4.0, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 21, 'Kleur' => 'Wit'],
        'Toshiba Haori RAS-B10N4KVRG-E' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.2, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 20, 'Kleur' => 'Grijs'],
        'LG ArtCool AC09BK' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.3, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 19, 'Kleur' => 'Zwart'],
        'Panasonic Etherea CS-Z25ZKEW' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.4, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 19, 'Kleur' => 'Wit'],
        'Daikin FCAG35B' => ['Koelvermogen' => 3.4],
        'Mitsubishi Electric SLZ-M35FA' => ['Koelvermogen' => 3.5],
        'Daikin Perfera FVXM35A' => ['Koelvermogen' => 3.5],
        'Mitsubishi Electric MFZ-KT35VG' => ['Koelvermogen' => 3.5],
        'Daikin RXM25R' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.4, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 46],
        'Mitsubishi Electric MUZ-LN25VG' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.2, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 45],
        'Toshiba RAS-10J2AVSG-E1' => ['Koelvermogen' => 2.5, 'Verwarmingsvermogen' => 3.2, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 46],
        'Daikin Perfera CTXM15R' => ['Koelvermogen' => 1.5],
        'Mitsubishi Electric MSZ-AP20VG' => ['Koelvermogen' => 2.0],
        'Daikin 2MXM50A' => ['Koelvermogen' => 5.0, 'Verwarmingsvermogen' => 5.6, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 46],
        'Daikin 3MXM52A' => ['Koelvermogen' => 5.2, 'Verwarmingsvermogen' => 6.8, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 46],
        'Daikin 4MXM80A' => ['Koelvermogen' => 8.0, 'Verwarmingsvermogen' => 9.6, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 49],
        'Mitsubishi Electric MXZ-3F54VF' => ['Koelvermogen' => 5.4, 'Verwarmingsvermogen' => 7.0, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 46],
        'Daikin VRV 5 RXYA8A' => ['Koelvermogen' => 22.4, 'Koudemiddel' => 'R32'],
        'Mitsubishi Electric City Multi PUMY-SP112VKM' => ['Koelvermogen' => 12.5, 'Koudemiddel' => 'R410A'],
        'Daikin FXSA50A' => ['Koelvermogen' => 5.6],
        'Mitsubishi Electric PEFY-P40VMA-E' => ['Koelvermogen' => 4.5],
        'Vaillant aroTHERM plus VWL 75/6 A' => ['Verwarmingsvermogen' => 7.0, 'Koudemiddel' => 'R290', 'Energielabel' => 'A+++', 'Geluidsniveau' => 54],
        'Daikin Altherma 3 M EBLA08E3V3' => ['Verwarmingsvermogen' => 8.0, 'Koudemiddel' => 'R32', 'Energielabel' => 'A+++', 'Geluidsniveau' => 58],
        'LG Therma V HM091MR.U44' => ['Verwarmingsvermogen' => 9.0, 'Koudemiddel' => 'R32', 'Energielabel' => 'A++', 'Geluidsniveau' => 60],
        'Bosch Compress 7400i AW 7' => ['Verwarmingsvermogen' => 7.0, 'Koudemiddel' => 'R290', 'Energielabel' => 'A+++', 'Geluidsniveau' => 53],
        'Mitsubishi Electric Ecodan PUZ-WM85VAA' => ['Verwarmingsvermogen' => 8.5, 'Koudemiddel' => 'R32'],
        'Mitsubishi Electric Ecodan ERST20D-VM2D' => ['Inhoud' => 200],
        'Daikin Altherma 3 R EHVH08S23E6V' => ['Inhoud' => 230],
        'Intergas Xtend' => ['Verwarmingsvermogen' => 5.0, 'Koudemiddel' => 'R290'],
        'Remeha Elga Ace 4 kW' => ['Verwarmingsvermogen' => 4.0, 'Koudemiddel' => 'R32'],
        'Itho Daalderop WPU 5G' => ['Verwarmingsvermogen' => 6.0],
        'NIBE S1255-6' => ['Verwarmingsvermogen' => 6.0],
        'Atlantic Explorer V4 270 l' => ['Inhoud' => 270, 'Energielabel' => 'A+'],
        'Ariston Nuos Evo A+ 110' => ['Inhoud' => 110, 'Energielabel' => 'A+'],
        'Intergas Xtreme 36' => ['Verwarmingsvermogen' => 30.0, 'CW-klasse' => 'CW5', 'Energielabel' => 'A'],
        'Remeha Tzerra Ace 28c' => ['Verwarmingsvermogen' => 24.0, 'CW-klasse' => 'CW4', 'Energielabel' => 'A'],
        'Vaillant ecoTEC plus VHR 30-36/5-5' => ['Verwarmingsvermogen' => 30.0, 'CW-klasse' => 'CW5', 'Energielabel' => 'A'],
        'Nefit Bosch ProLine NxT 28' => ['Verwarmingsvermogen' => 24.0, 'CW-klasse' => 'CW4', 'Energielabel' => 'A'],
        'ATAG i36C' => ['Verwarmingsvermogen' => 30.0, 'CW-klasse' => 'CW5', 'Energielabel' => 'A'],
        'Vaillant allSTOR VPS 300/3-5' => ['Inhoud' => 300],
        'Zehnder ComfoAir Q350' => ['Luchtdebiet' => 350, 'Energielabel' => 'A+', 'Geluidsniveau' => 37],
        'Brink Flair 325' => ['Luchtdebiet' => 325, 'Energielabel' => 'A+', 'Geluidsniveau' => 39],
        'Itho Daalderop HRU ECO 350' => ['Luchtdebiet' => 350, 'Energielabel' => 'A', 'Geluidsniveau' => 40],
        'Itho Daalderop CVE-S ECO RFT' => ['Luchtdebiet' => 325],
        'Zehnder ComfoFan S' => ['Luchtdebiet' => 300],
        'Itho Daalderop Mono-plus 80 l' => ['Inhoud' => 80],
        'Ariston Velis Evo 80' => ['Inhoud' => 80],
        'tado° Slimme Thermostaat X' => ['Kleur' => 'Wit'],
        'Honeywell Lyric T6' => ['Kleur' => 'Zwart'],
        'Google Nest Learning Thermostat' => ['Kleur' => 'Zilver'],
        'Remeha eTwist' => ['Kleur' => 'Wit'],
        'SMA Sunny Boy 5.0' => ['Nominaal vermogen' => 5.0],
        'SolarEdge SE5K-RWS' => ['Nominaal vermogen' => 5.0],
        'LONGi Hi-MO 6 430 Wp' => ['Piekvermogen' => 430, 'Kleur' => 'Zwart'],
        'Jinko Tiger Neo 435 Wp' => ['Piekvermogen' => 435, 'Kleur' => 'Zwart'],
        'Danfoss Optyma Plus OP-LPHM018' => ['Koelvermogen' => 2.7, 'Koudemiddel' => 'R449A'],
        'Flamco Flexcon R 12' => ['Inhoud' => 12],
    ],
];
