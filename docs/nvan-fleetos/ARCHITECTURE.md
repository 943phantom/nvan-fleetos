# NVAN FleetOS — Architecture & Zero-Cost Production Deployment Guide

## System Architecture

```mermaid
flowchart TB
    Internet["Drivers, Clients & Dispatchers (HTTPS)"] --> CF["Cloudflare Tunnel (nvan-fleetos)"]
    CF --> HTTPD["httpd (:80) / API Gateway"]
    CF --> CONSOLE["Ember Console & Public PWA (/pod, /track, /showcase)"]
    CF --> SOCKET["SocketCluster Telematics (:8000)"]
    HTTPD --> API["Laravel / FleetOS Core API"]
    API --> MYSQL["MySQL 8.0-oracle"]
    API --> REDIS["Redis 7 Cache & Queues"]
    API --> R2["Cloudflare R2 (10GB Free / Zero Egress)"]
```

## Core Operational Modules (Chapters 1–10)
1. **Chapter 1 (Platform Core):** Multi-arch (`amd64` + `arm64`) containers, Oracle Ampere A1 Always Free, Cloudflare Tunnel HTTPS.
2. **Chapter 2 (Compliance & HSN Risk Shield):** `17,491`-code offline CBIC HSN matcher, Lorry Receipt GST/RCM calculator, e-Way Bill 200 km/day NH-48 expiry guard, and mandatory cargo safety checklists.
3. **Chapter 3 (Asset Fleet Ops — NVAN):** Vehicle PUC/Insurance/Fitness/Permit compliance alerts, driver roster + WhatsApp dispatch, SocketCluster GPS geofences, and diesel mileage audit.
4. **Chapter 4 (Freight Brokerage & LTL — Shreenath):** Broker PAN/IFSC/194C/206AA TDS, two-leg margin locking, digital LHCs, POD-locked balance payouts, truck breakdown transshipment, and LTL cross-dock counters.
5. **Chapter 5 (Multimodal EXIM & AIS — FastExim):** ISO-6346 containers with VGM & dual RFID seals, live AIS polling + OpenSeaMap, Indian port berthing lineups (`INMUN`, `INHZA`, `INNSA`, `INIXY`), demurrage alarms, and EXIM Document Vault.
6. **Chapter 6 (Native Unified e-POD & Vision AI):** Zero-install `/pod/:token` mobile PWA with offline queue, Haversine gate geostamping, Gemini Vision OCR (stamp, signature, damage remarks), and immutable R2 archival.
7. **Chapter 7 (Commercial SaaS & RBAC):** Multi-tenant isolation, custom domains, 4 SaaS subscription tiers, self-service CSV onboarding wizard, and 7-role RBAC matrix.
8. **Chapter 8 (Customer Portals & Comms):** `/track/:code` public consignment tracker, WhatsApp + free Email milestone dispatcher, and `/showcase` live ROI estimator.
9. **Chapter 9 (GTM & Open-Source Engine):** Verified Indian logistics ROI case studies, Section 129 & AIS technical SEO guides, and TMS comparison matrix.
10. **Chapter 10 (Enterprise Security & DR):** Tamper-evident SHA-256 chained audit ledger, encrypted R2 MySQL backups, Octane/Redis diagnostics, and 100% automated CI test coverage gates.
