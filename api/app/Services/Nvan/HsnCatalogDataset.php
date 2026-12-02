<?php

namespace App\Services\Nvan;

class HsnCatalogDataset
{
    /**
     * All official CBIC HSN Chapters (01-99, chapter 77 reserved by WCO) mapped to default GST rate and risk profile.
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
            '07' => ['title' => 'Edible vegetables and roots', 'gst_rate' => 0.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '08' => ['title' => 'Edible fruit and nuts', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            '09' => ['title' => 'Coffee, tea, mate and spices', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '10' => ['title' => 'Cereals (wheat, rice, maize)', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '11' => ['title' => 'Milling industry products, malt, starches', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '12' => ['title' => 'Oil seeds, oleaginous fruits, industrial grains', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '13' => ['title' => 'Lac, gums, resins and vegetable saps', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '14' => ['title' => 'Vegetable plaiting materials', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '15' => ['title' => 'Animal or vegetable fats and oils', 'gst_rate' => 5.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '16' => ['title' => 'Preparations of meat, fish or crustaceans', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            '17' => ['title' => 'Sugars and sugar confectionery', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '18' => ['title' => 'Cocoa and cocoa preparations', 'gst_rate' => 18.0, 'risk_profile' => 'PHARMA_COLD'],
            '19' => ['title' => 'Preparations of cereals, flour, starch or milk', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            '20' => ['title' => 'Preparations of vegetables, fruit or nuts', 'gst_rate' => 12.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '21' => ['title' => 'Miscellaneous edible preparations', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '22' => ['title' => 'Beverages, spirits and vinegar', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            '23' => ['title' => 'Residues and waste from food industries, animal fodder', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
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
            '68' => ['title' => 'Articles of stone, plaster, cement, asbestos, mica', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '69' => ['title' => 'Ceramic products, sanitaryware and vitrified tiles', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            '70' => ['title' => 'Glass and glassware', 'gst_rate' => 18.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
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
            '84' => ['title' => 'Nuclear reactors, boilers, machinery and mechanical appliances', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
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
     * High-frequency 4/6/8-digit freight & logistics HSN entries with trade slang keywords.
     *
     * @return array<int, array{hsn_code: string, chapter: string, heading: string, description: string, keywords: string, gst_rate: float, risk_profile: string}>
     */
    public static function detailedItems(): array
    {
        return [
            ['hsn_code' => '7208', 'chapter' => '72', 'heading' => '7208', 'description' => 'Flat-rolled products of iron or non-alloy steel, hot-rolled coils and plates', 'keywords' => 'steel coil hr coil ms sheet iron plate hot rolled metal', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '7209', 'chapter' => '72', 'heading' => '7209', 'description' => 'Cold-rolled flat steel sheets and coils', 'keywords' => 'cr coil cold rolled steel sheet gp sheet', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '7214', 'chapter' => '72', 'heading' => '7214', 'description' => 'TMT bars, iron rods and structural steel bars', 'keywords' => 'tmt bar sariya iron rod rebar steel billet', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '7306', 'chapter' => '73', 'heading' => '7306', 'description' => 'Tubes, pipes and hollow profiles of iron or steel', 'keywords' => 'ms pipe steel tube scaffolding pipe gi pipe', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '5205', 'chapter' => '52', 'heading' => '5205', 'description' => 'Cotton yarn (other than sewing thread)', 'keywords' => 'cotton yarn cone bag spinning yarn', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '5208', 'chapter' => '52', 'heading' => '5208', 'description' => 'Woven fabrics of cotton (grey cloth / taka / than)', 'keywords' => 'cotton grey fabric cloth than taka textile surat bale', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '5407', 'chapter' => '54', 'heading' => '5407', 'description' => 'Woven fabrics of synthetic filament yarn (polyester / nylon)', 'keywords' => 'polyester fabric synthetic saree dress material surat', 'gst_rate' => 5.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '6109', 'chapter' => '61', 'heading' => '6109', 'description' => 'T-shirts, singlets and knitted garments', 'keywords' => 'garments apparel tshirt ready made cloth box', 'gst_rate' => 12.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '8708', 'chapter' => '87', 'heading' => '8708', 'description' => 'Parts and accessories of motor vehicles (chassis, brackets, stampings)', 'keywords' => 'auto parts car chassis bracket bumper stamping sanand oem', 'gst_rate' => 28.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            ['hsn_code' => '4011', 'chapter' => '40', 'heading' => '4011', 'description' => 'New pneumatic tyres, of rubber', 'keywords' => 'truck tyre car tire tube rubber radial', 'gst_rate' => 28.0, 'risk_profile' => 'HIGH_VALUE_AUTO'],
            ['hsn_code' => '8507', 'chapter' => '85', 'heading' => '8507', 'description' => 'Electric accumulators and lithium-ion / lead-acid batteries', 'keywords' => 'battery inverter automotive battery lithium ev pack', 'gst_rate' => 28.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            ['hsn_code' => '2807', 'chapter' => '28', 'heading' => '2807', 'description' => 'Sulphuric acid and industrial corrosive acids', 'keywords' => 'acid sulphuric chemical tanker corrosive hazmat', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            ['hsn_code' => '2902', 'chapter' => '29', 'heading' => '2902', 'description' => 'Cyclic hydrocarbons and industrial liquid solvents', 'keywords' => 'solvent benzene toluene xylene liquid chemical drum flammable', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            ['hsn_code' => '3506', 'chapter' => '35', 'heading' => '3506', 'description' => 'Prepared glues and industrial adhesives', 'keywords' => 'adhesive glue resin industrial chemical drum', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            ['hsn_code' => '3808', 'chapter' => '38', 'heading' => '3808', 'description' => 'Insecticides, pesticides and agrochemical formulations', 'keywords' => 'pesticide agrochemical herbicide insecticide drum', 'gst_rate' => 18.0, 'risk_profile' => 'HAZMAT_CHEMICALS'],
            ['hsn_code' => '3004', 'chapter' => '30', 'heading' => '3004', 'description' => 'Medicaments, tablets, injectables and pharmaceutical formulations', 'keywords' => 'pharma medicine tablet syrup injectable vaccine cold chain', 'gst_rate' => 12.0, 'risk_profile' => 'PHARMA_COLD'],
            ['hsn_code' => '3901', 'chapter' => '39', 'heading' => '3901', 'description' => 'Polymers of ethylene, LDPE/HDPE/PP plastic granules', 'keywords' => 'plastic granule polymer pp hdpe ldpe dana reliance bag', 'gst_rate' => 18.0, 'risk_profile' => 'STANDARD_GENERAL'],
            ['hsn_code' => '4819', 'chapter' => '48', 'heading' => '4819', 'description' => 'Cartons, boxes and corrugated paper packaging', 'keywords' => 'corrugated box carton kraft paper packaging', 'gst_rate' => 18.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '2523', 'chapter' => '25', 'heading' => '2523', 'description' => 'Portland cement, clinker and hydraulic cements', 'keywords' => 'cement bag opc ppc clinker bulk', 'gst_rate' => 28.0, 'risk_profile' => 'TEXTILES_MOISTURE'],
            ['hsn_code' => '6907', 'chapter' => '69', 'heading' => '6907', 'description' => 'Ceramic flags, paving and vitrified floor/wall tiles (Morbi)', 'keywords' => 'ceramic tile vitrified morbi marble granite slab', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '8481', 'chapter' => '84', 'heading' => '8481', 'description' => 'Industrial valves, taps, cocks and pipeline machinery', 'keywords' => 'industrial valve pump machinery spare cnc', 'gst_rate' => 18.0, 'risk_profile' => 'HEAVY_STEEL'],
            ['hsn_code' => '8609', 'chapter' => '86', 'heading' => '8609', 'description' => 'ISO freight containers specially designed for multimodal carriage', 'keywords' => 'exim container 20ft 40ft teu iso shipping icd port cfs', 'gst_rate' => 18.0, 'risk_profile' => 'EXIM_CONTAINER'],
            ['hsn_code' => '9965', 'chapter' => '99', 'heading' => '9965', 'description' => 'Goods transport agency (GTA) road freight services', 'keywords' => 'gta freight transport lorry receipt lr bilty road haulage', 'gst_rate' => 5.0, 'risk_profile' => 'STANDARD_GENERAL'],
        ];
    }

    /**
     * Build the full catalog rows (all 98 chapters + detailed 4-digit freight HSN codes).
     *
     * @return array<int, array{hsn_code: string, chapter: string, heading: string, description: string, keywords: string, gst_rate: float, cess_rate: float, risk_profile: string, checklist_template_key: string}>
     */
    public static function allRows(): array
    {
        $rows = [];
        foreach (self::chapters() as $chapter => $meta) {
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

        foreach (self::detailedItems() as $item) {
            $rows[] = [
                'hsn_code' => $item['hsn_code'],
                'chapter' => $item['chapter'],
                'heading' => $item['heading'],
                'description' => $item['description'],
                'keywords' => $item['keywords'],
                'gst_rate' => $item['gst_rate'],
                'cess_rate' => 0.0,
                'risk_profile' => $item['risk_profile'],
                'checklist_template_key' => $item['risk_profile'],
            ];
        }

        return $rows;
    }
}
