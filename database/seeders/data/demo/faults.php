<?php

/**
 * Maximum faults for the demo: what each measurement should read, and four
 * sets that show what the canvas can do, one of them for a single product. The
 * nominal values sit in the middle of the ranges in checklists.php and the
 * faults a little inside their edges, so some finished keuringen have a reading
 * outside and most do not.
 *
 * 'nominals' is question => [value, unit]; a question left out keeps none, as
 * the refrigerant charge does: it differs per installation.
 *
 * A set lists its product types or its single products (by model), its groups
 * (with the questions in them) and its loose questions, each with its rules:
 * [kind, value], kind 'relative' (percent of the nominal value) or 'absolute'
 * (in the unit). Comparisons name two loose questions. A product with a set of
 * its own is judged by that one, not by the set of its product type.
 */
return [
    'nominals' => [
        'Uitblaastemperatuur koelen (°C)' => [11.5, '°C'],
        'Zuigdruk (bar)' => [9.5, 'bar'],
        'Persdruk (bar)' => [25, 'bar'],
        'Stroomopname compressor (A)' => [5.5, 'A'],
        'Waterdruk installatie (bar)' => [1.75, 'bar'],
        'Aanvoertemperatuur (°C)' => [40, '°C'],
        'Voordruk expansievat (bar)' => [1.0, 'bar'],
        'Rookgasanalyse CO₂ (%)' => [9.1, '%'],
        'CO-waarde (ppm)' => [30, 'ppm'],
        'Waterdruk (bar)' => [1.7, 'bar'],
        'Luchtdebiet (m³/h)' => [250, 'm³/h'],
        'Temperatuur tapwater (°C)' => [58, '°C'],
        'Celtemperatuur (°C)' => [2.5, '°C'],
    ],

    'sets' => [
        'Airco buitendelen' => [
            'types' => ['Buitendeel single split', 'Buitendeel multi split', 'Buitendeel VRF', 'Condensing unit'],
            'groups' => [
                'Koudemiddeldrukken' => [
                    'combine' => 'widest',
                    'rules' => [['relative', 8], ['absolute', 1]],
                    'checks' => ['Zuigdruk (bar)', 'Persdruk (bar)'],
                ],
            ],
            'loose' => [
                'Stroomopname compressor (A)' => [['relative', 30]],
                'Koudemiddelinhoud (kg)' => [],
            ],
            'comparisons' => [],
        ],
        'Warmtepompen' => [
            'types' => ['Monoblock warmtepomp', 'Split warmtepomp buitendeel', 'Hydrobox binnenunit', 'Hybride warmtepomp', 'Bodem-water warmtepomp'],
            'groups' => [],
            'loose' => [
                'Waterdruk installatie (bar)' => [['absolute', 0.3]],
                'Voordruk expansievat (bar)' => [['absolute', 0.25]],
                'Aanvoertemperatuur (°C)' => [['relative', 10]],
            ],
            'comparisons' => [
                ['Waterdruk installatie (bar)', 'Voordruk expansievat (bar)', [['absolute', 0.3]]],
            ],
        ],
        'CV-ketels' => [
            'types' => ['CV-ketel'],
            'groups' => [],
            'loose' => [
                'Rookgasanalyse CO₂ (%)' => [['absolute', 0.3]],
                'CO-waarde (ppm)' => [['absolute', 25]],
                'Waterdruk (bar)' => [['absolute', 0.3], ['relative', 15]],
            ],
            'comparisons' => [],
        ],
        'Remeha Tzerra Ace (fabrieksopgave)' => [
            'products' => ['Tzerra Ace 28c'],
            'groups' => [],
            'loose' => [
                'Rookgasanalyse CO₂ (%)' => [['absolute', 0.2]],
                'CO-waarde (ppm)' => [['absolute', 15]],
                'Waterdruk (bar)' => [['absolute', 0.3], ['relative', 15]],
            ],
            'comparisons' => [],
        ],
    ],
];
