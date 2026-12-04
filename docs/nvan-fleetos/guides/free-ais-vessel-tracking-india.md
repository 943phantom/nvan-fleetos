# Free AIS Vessel Tracking & Demurrage Prevention for Indian Freight Forwarders

International forwarders moving containers through **Adani Mundra (`INMUN`)**, **Hazira (`INHZA`)**, **JNPA Nhava Sheva (`INNSA`)**, and **Deendayal Kandla (`INIXY`)** lose lakhs in ground rent when CFS trailers arrive blindly.

- **Poll by IMO Check-Digit & MMSI:** Validate 7-digit IMO check digits and 9-digit MMSI numbers against open AIS feeds paired with **OpenSeaMap (`tiles.openseamap.org/seamark`)** nautical charts.
- **Berthing Lineup Synchronization:** Normalize public port berthing feeds (`AT_HIGH_SEA` -> `AT_ANCHORAGE` -> `BERTHED_DISCHARGING` -> `CUSTOMS_CLEARED` -> `GROUNDED_IN_CFS`).
- **48h/24h Free-Time Alarms & JIT Dispatch:** Calculate remaining free days continuously and dispatch flatbed trailers just in time as containers ground in CFS.
