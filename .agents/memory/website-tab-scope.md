---
name: Website-fane i SaaS-portalen
description: Hvilke kolonner i tenant_website_general som er eksplisitt utelatt fra Website-fanen, og presentasjonsregler for navigasjon og alpha.
---

Disse 16 kolonnene i `tenant_website_general` brukes ikke og skal aldri vises, redigeres eller eksponeres i SaaS-portalens Website-fane (heller ikke via dynamisk felt-oppdagelse):
`hero_description`, `hero_image_url`, `hero_button_text`, `hero_button_url`, `contact_email`, `contact_phone`, `contact_address`, `footer_text`, `button_style`, `primary_color`, `secondary_color`, `header_layout`, `footer_layout`, `favicon_url`, `logo_url`, `border_radius`.

`nav_style` skal presenteres som én kompakt nedtrekksmeny (ikke kortrutenett), og alpha (`header_bg_alpha` / `nav_bg_alpha`) endrer kun bakgrunnsflaten uten blur.

**Why:** Brukeren avklarte eksplisitt at disse 16 kolonnene ikke brukes i kundesiden og ikke skal inn i administrasjonsgrensesnittet, og at navigasjonsstil skal være en enkel dropdown.
**How to apply:** Ved alle fremtidige endringer i Website-fanen eller tilhørende API-tjeneste må disse kolonnene holdes ekskludert fra både UI og skrive-/lese-allowlist.
