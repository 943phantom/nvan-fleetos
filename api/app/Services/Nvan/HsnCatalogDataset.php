<?php

namespace App\Services\Nvan;

class HsnCatalogDataset
{
    /**
     * Official CBIC HSN Chapters (01-99, chapter 77 reserved) mapped to default GST rate and 10 logistics risk profiles.
     *
     * @return array<string, array{title: string, gst_rate: float, risk_profile: string}>
     */
    public static function chapters(): array
    {
        return [
            '01' => ['title' => 'Live animals', 'gst_rate' => 0.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '02' => ['title' => 'Meat and edible meat offal', 'gst_rate' => 5.0, 'risk_profile' => 'PHARMA_COLD'],
            '03' => ['title' => 'Fish, crustaceans and aquatic invertebrates', 'gst_rate' => 5.0, 'risk_profile' => 'PHARMA_COLD'],
            '04' => ['title' => 'Dairy produce, eggs, natural honey', 'gst_rate' => 5.0, 'risk_profile' => 'PHARMA_COLD'],
            '05' => ['title' => 'Products of animal origin', 'gst_rate' => 5.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '06' => ['title' => 'Live trees, plants, bulbs and cut flowers', 'gst_rate' => 0.0, 'risk_profile' => 'PHARMA_COLD'],
            '07' => ['title' => 'Edible vegetables and roots', 'gst_rate' => 0.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '08' => ['title' => 'Edible fruit and nuts', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            '09' => ['title' => 'Coffee, tea, mate and spices', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '10' => ['title' => 'Cereals (wheat, rice, maize)', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '11' => ['title' => 'Milling industry products, malt, starches', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '12' => ['title' => 'Oil seeds, oleaginous fruits, industrial grains', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '13' => ['title' => 'Lac, gums, resins and vegetable saps', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '14' => ['title' => 'Vegetable plaiting materials', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '15' => ['title' => 'Animal or vegetable fats and oils', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '16' => ['title' => 'Preparations of meat, fish or crustaceans', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            '17' => ['title' => 'Sugars and sugar confectionery', 'gst_rate' => 18.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '18' => ['title' => 'Cocoa and cocoa preparations', 'gst_rate' => 18.0, 'risk_profile' => 'PHARMA_COLD'],
            '19' => ['title' => 'Preparations of cereals, flour, starch or milk', 'gst_rate' => 18.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '20' => ['title' => 'Preparations of vegetables, fruit or nuts', 'gst_rate' => 12.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '21' => ['title' => 'Miscellaneous edible preparations', 'gst_rate' => 18.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '22' => ['title' => 'Beverages, spirits and vinegar', 'gst_rate' => 18.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '23' => ['title' => 'Residues and waste from food industries, animal fodder', 'gst_rate' => 5.0, 'risk_profile' => 'FOOD_AGRI_BULK'],
            '24' => ['title' => 'Tobacco and manufactured tobacco substitutes', 'gst_rate' => 28.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '25' => ['title' => 'Salt, sulphur, earths, stone, plaster, lime and cement', 'gst_rate' => 28.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '26' => ['title' => 'Ores, slag and ash', 'gst_rate' => 5.0, 'risk_profile' => 'HEAVY_STEEL'],
            '27' => ['title' => 'Mineral fuels, mineral oils, lubricants and waxes', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '28' => ['title' => 'Inorganic chemicals and compounds', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '29' => ['title' => 'Organic chemicals and industrial solvents', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '30' => ['title' => 'Pharmaceutical products and medicaments', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            '31' => ['title' => 'Fertilisers', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '32' => ['title' => 'Tanning, dyeing extracts, dyes, pigments, paints', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '33' => ['title' => 'Essential oils, perfumery, cosmetics', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '34' => ['title' => 'Soap, organic surface-active agents, washing preparations', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '35' => ['title' => 'Albuminoidal substances, modified starches, glues, adhesives', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '36' => ['title' => 'Explosives, pyrotechnic products, matches', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '37' => ['title' => 'Photographic or cinematographic goods', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '38' => ['title' => 'Miscellaneous chemical products and agrochemicals', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '39' => ['title' => 'Plastics, polymers and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '40' => ['title' => 'Rubber and tyres/tubes thereof', 'gst_rate' => 28.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '41' => ['title' => 'Raw hides, skins and leather', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '42' => ['title' => 'Articles of leather, travel goods and bags', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '43' => ['title' => 'Furskins and artificial fur', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '44' => ['title' => 'Wood, timber, plywood and articles of wood', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '45' => ['title' => 'Cork and articles of cork', 'gst_rate' => 12.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '46' => ['title' => 'Manufactures of straw, esparto or basketware', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '47' => ['title' => 'Pulp of wood or fibrous cellulosic material', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '48' => ['title' => 'Paper, paperboard and corrugated cartons', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '49' => ['title' => 'Printed books, newspapers, pictures and labels', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '50' => ['title' => 'Silk yarn and woven fabrics', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '51' => ['title' => 'Wool, fine or coarse animal hair yarn', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '52' => ['title' => 'Cotton, cotton yarn and grey/woven fabrics', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '53' => ['title' => 'Other vegetable textile fibres, jute yarn and fabrics', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '54' => ['title' => 'Man-made filaments and polyester/nylon fabrics', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '55' => ['title' => 'Man-made staple fibres', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '56' => ['title' => 'Wadding, felt, nonwovens, ropes and cables', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '57' => ['title' => 'Carpets and other textile floor coverings', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '58' => ['title' => 'Special woven fabrics, lace and embroidery', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '59' => ['title' => 'Impregnated, coated or laminated textile fabrics', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '60' => ['title' => 'Knitted or crocheted fabrics', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '61' => ['title' => 'Articles of apparel and clothing, knitted', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '62' => ['title' => 'Articles of apparel and clothing, not knitted', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '63' => ['title' => 'Other made up textile articles, sacks and bags', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '64' => ['title' => 'Footwear, gaiters and parts thereof', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '65' => ['title' => 'Headgear and parts thereof', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '66' => ['title' => 'Umbrellas, walking sticks and parts', 'gst_rate' => 12.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '67' => ['title' => 'Prepared feathers and artificial flowers', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '68' => ['title' => 'Articles of stone, plaster, cement, marble, granite', 'gst_rate' => 18.0, 'risk_profile' => 'FRAGILE_CERAMIC_GLASS'],
            '69' => ['title' => 'Ceramic products, sanitaryware and vitrified tiles', 'gst_rate' => 18.0, 'risk_profile' => 'FRAGILE_CERAMIC_GLASS'],
            '70' => ['title' => 'Glass and glassware', 'gst_rate' => 18.0, 'risk_profile' => 'FRAGILE_CERAMIC_GLASS'],
            '71' => ['title' => 'Natural pearls, precious stones and metals', 'gst_rate' => 3.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '72' => ['title' => 'Iron and steel (coils, HR/CR sheets, bars, billets)', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '73' => ['title' => 'Articles of iron or steel (pipes, fasteners, structures)', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '74' => ['title' => 'Copper and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '75' => ['title' => 'Nickel and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '76' => ['title' => 'Aluminium and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '78' => ['title' => 'Lead and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '79' => ['title' => 'Zinc and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '80' => ['title' => 'Tin and articles thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '81' => ['title' => 'Other base metals and cermets', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '82' => ['title' => 'Tools, implements, cutlery of base metal', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '83' => ['title' => 'Miscellaneous articles of base metal', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '84' => ['title' => 'Nuclear reactors, boilers, machinery and mechanical appliances', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_MACHINERY_ODC'],
            '85' => ['title' => 'Electrical machinery, transformers, batteries, electronics', 'gst_rate' => 18.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '86' => ['title' => 'Railway locomotives and freight containers', 'gst_rate' => 18.0, 'risk_profile' => 'EXIM_CONTAINER'],
            '87' => ['title' => 'Vehicles, chassis, auto components and accessories', 'gst_rate' => 28.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '88' => ['title' => 'Aircraft, spacecraft and parts thereof', 'gst_rate' => 18.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '89' => ['title' => 'Ships, boats and floating structures', 'gst_rate' => 5.0, 'risk_profile' => 'EXIM_CONTAINER'],
            '90' => ['title' => 'Optical, medical, surgical and precision instruments', 'gst_rate' => 18.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '91' => ['title' => 'Clocks and watches', 'gst_rate' => 18.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '92' => ['title' => 'Musical instruments', 'gst_rate' => 12.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '93' => ['title' => 'Arms and ammunition', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            '94' => ['title' => 'Furniture, bedding, mattresses, lamps', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '95' => ['title' => 'Toys, games and sports requisites', 'gst_rate' => 12.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '96' => ['title' => 'Miscellaneous manufactured articles', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '97' => ['title' => 'Works of art and antiques', 'gst_rate' => 12.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            '98' => ['title' => 'Project imports, laboratory chemicals and passenger baggage', 'gst_rate' => 18.0, 'risk_profile' => 'EXIM_CONTAINER'],
            '99' => ['title' => 'Services (SAC - Goods Transport Agency / Freight Forwarding)', 'gst_rate' => 5.0, 'risk_profile' => 'STANDARD_GENERAL'],
        ];
    }

    /**
     * Logistics trade-slang enrichment keywords for top freight headings.
     *
     * @var array<string, string>
     */
    private const LOGISTICS_KEYWORDS = [
        '7208' => 'steel coil hr coil ms sheet iron plate hot rolled metal',
        '7209' => 'cr coil cold rolled steel sheet gp sheet',
        '7214' => 'tmt bar sariya iron rod rebar steel billet',
        '7306' => 'ms pipe steel tube scaffolding pipe gi pipe',
        '5205' => 'cotton yarn cone bag spinning yarn',
        '5208' => 'cotton grey fabric cloth than taka textile surat bale',
        '5407' => 'polyester fabric synthetic saree dress material surat',
        '6109' => 'garments apparel tshirt ready made cloth box',
        '8708' => 'auto parts car chassis bracket bumper stamping sanand oem',
        '4011' => 'truck tyre car tire tube rubber radial',
        '8507' => 'battery inverter automotive battery lithium ev pack hazmat',
        '2807' => 'acid sulphuric chemical tanker corrosive hazmat',
        '2902' => 'solvent benzene toluene xylene liquid chemical drum flammable',
        '3506' => 'adhesive glue resin industrial chemical drum',
        '3808' => 'pesticide agrochemical herbicide insecticide drum',
        '3004' => 'pharma medicine tablet syrup injectable vaccine cold chain',
        '3901' => 'plastic granule polymer pp hdpe ldpe dana reliance bag',
        '4819' => 'corrugated box carton kraft paper packaging',
        '2523' => 'cement bag opc ppc clinker bulk',
        '6907' => 'ceramic tile vitrified morbi marble granite slab',
        '8481' => 'industrial valve pump machinery spare cnc',
        '8609' => 'exim container 20ft 40ft teu iso shipping icd port cfs',
        '9965' => 'gta freight transport lorry receipt lr bilty road haulage',
    ];

    /**
     * Load the full official CBIC HSN + SAC dataset (17,393 codes + 98 chapters).
     *
     * @return array<int, array{hsn_code: string, chapter: string, heading: string, description: string, keywords: string, gst_rate: float, cess_rate: float, risk_profile: string, checklist_template_key: string}>
     */
    public static function allRows(): array
    {
        $chapters = self::chapters();
        $rows = [];
        $seen = [];

        foreach ($chapters as $chapter => $meta) {
            $seen[$chapter] = true;
            $rows[] = [
                'hsn_code' => $chapter,
                'chapter' => $chapter,
                'heading' => $chapter,
                'description' => 'Chapter ' . $chapter . ': ' . $meta['title'],
                'keywords' => strtolower($meta['title']) . ' chapter ' . $chapter,
                'gst_rate' => $meta['gst_rate'],
                'cess_rate' => 0.0,
                'risk_profile' => $meta['risk_profile'],
                'checklist_template_key' => $meta['risk_profile'],
            ];
        }

        $gzPath = database_path('data/cbic-hsn-sac-codes.json.gz');
        if (is_file($gzPath)) {
            $decoded = json_decode((string) gzdecode((string) file_get_contents($gzPath)), true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $code = (string) ($item[0] ?? '');
                    if ($code === '' || isset($seen[$code])) {
                        continue;
                    }
                    $seen[$code] = true;
                    $chapter = (string) ($item[1] ?? substr($code, 0, 2));
                    $heading = (string) ($item[2] ?? substr($code, 0, 4));
                    $desc = (string) ($item[3] ?? '');
                    $chapterMeta = $chapters[$chapter] ?? ['gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'];
                    $gstRate = $item[4] !== null ? (float) $item[4] : $chapterMeta['gst_rate'];
                    $riskProfile = self::classifyRiskProfile($code, $chapter, $desc, $chapterMeta['risk_profile']);
                    $extraKeywords = self::LOGISTICS_KEYWORDS[$code] ?? self::LOGISTICS_KEYWORDS[$heading] ?? '';

                    $rows[] = [
                        'hsn_code' => $code,
                        'chapter' => $chapter,
                        'heading' => $heading,
                        'description' => $desc,
                        'keywords' => trim($extraKeywords . ' ' . $heading . ' ' . $chapter),
                        'gst_rate' => $gstRate,
                        'cess_rate' => 0.0,
                        'risk_profile' => $riskProfile,
                        'checklist_template_key' => $riskProfile,
                    ];
                }
            }
        }

        return $rows;
    }

    public static function classifyRiskProfile(string $code, string $chapter, string $desc, string $chapterDefault): string
    {
        $lower = strtolower($desc);
        if ($code === '8609' || str_contains($lower, 'freight container')) {
            return 'EXIM_CONTAINER';
        }
        if ($code === '8507' || str_contains($lower, 'flammable') || str_contains($lower, 'explosive') || str_contains($lower, 'acid')) {
            return 'HAZMAT_CHEMICALS';
        }

        return $chapterDefault;
    }
}
