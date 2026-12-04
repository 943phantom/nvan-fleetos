<?php

namespace App\Services\Nvan;

class GtmContentService
{
    /**
     * Verified NVAN FleetOS industry case studies for the public showcase & GTM portal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCaseStudies(): array
    {
        return [
            [
                'slug' => 'nvan-logistics-nh48-pod-turnaround',
                'customer' => 'NVAN Logistics',
                'corridor' => 'Ahmedabad – Sanand – Surat – Bhiwandi (NH-48)',
                'headline' => 'POD turnaround reduced from 14 days to 60 seconds along NH-48',
                'before_metric' => '14 days average physical courier POD return',
                'after_metric' => '60 seconds geostamped /pod/:id + Gemini Vision OCR approval',
                'impact_summary' => 'Eliminated billing delays on 30+ owned FTL linehaul trucks with automated e-Way Bill 4h/2h expiry guards.',
            ],
            [
                'slug' => 'shreenath-cargo-brokerage-pod-lock',
                'customer' => 'Shreenath Cargo Movers',
                'corridor' => 'Gujarat – Maharashtra Market Indents',
                'headline' => '100% elimination of disputed market truck hire balances via digital LHCs',
                'before_metric' => 'Ad-hoc paper loading memos and premature balance release',
                'after_metric' => 'Two-leg Margin Lock + Section 194C/206AA TDS + strict POD balance lock',
                'impact_summary' => 'Automated digital Lorry Hire Contracts with breakdown transshipment addendums and shortage claim deductions.',
            ],
            [
                'slug' => 'fastexim-ocean-ais-zero-demurrage',
                'customer' => 'FastExim Ocean Forwarding',
                'corridor' => 'INMUN / INHZA / INNSA / INIXY Port Gateways',
                'headline' => 'Zero port demurrage penalties through proactive AIS vessel synchronization',
                'before_metric' => 'Blind container trailer dispatch & unexpected CFS ground rent slabs',
                'after_metric' => '48h/24h free-time warnings + JIT flatbed trailer dispatch on customs clearance',
                'impact_summary' => 'Unified ISO container dual RFID seal verification and self-service Shipping Bill / BL Document Vault.',
            ],
        ];
    }

    /**
     * Technical SEO guides & competitor comparison matrix metadata.
     *
     * @return array<string, mixed>
     */
    public function getGtmPlaybook(): array
    {
        return [
            'case_studies' => $this->getCaseStudies(),
            'seo_guides' => [
                [
                    'slug' => 'gst-section-129-nh48-compliance',
                    'title' => 'How to avoid GST Section 129 penalties on NH-48',
                    'doc_path' => 'docs/nvan-fleetos/guides/gst-section-129-nh48-compliance.md',
                ],
                [
                    'slug' => 'free-ais-vessel-tracking-india',
                    'title' => 'Free AIS vessel tracking for Indian freight forwarders',
                    'doc_path' => 'docs/nvan-fleetos/guides/free-ais-vessel-tracking-india.md',
                ],
                [
                    'slug' => 'comparison-fleetos-vs-legacy-tms',
                    'title' => 'NVAN FleetOS vs. Legacy TMS vs. High-Cost Cloud SaaS',
                    'doc_path' => 'docs/nvan-fleetos/guides/comparison-fleetos-vs-legacy-tms.md',
                ],
            ],
            'community_channels' => ['GitHub', 'Reddit r/logistics & r/selfhosted', 'Hacker News Show HN', 'Docker Hub / GHCR'],
        ];
    }
}
