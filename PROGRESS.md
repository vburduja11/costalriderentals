# Coastal Ride Rentals — build progress

Plan: Notion "I10. Phased build plan". Each phase ends with passing tests and a local commit (no push, no deploy).

## Phases

- [x] 0 Foundation — Laravel 13, MySQL (Docker, port 3307), Filament 5 admin, MFA, roles, Pint/Larastan/Pest
- [x] 1 Settings and policies — 27 rules, rule-by-rule setup, owner approval, "Needs client approval" labels
- [x] 2 Fleet, places and extras
- [x] 3 Availability, pricing and holds
- [x] 4 Customer site, part 1 — homepage, fleet pages, booking steps 1–4
- [x] 5 Stripe payments — Payment Element, webhooks inbox, receipts, confirmation
- [x] Site pages — About Us, FAQ, Contact (own pages), contact form via SMTP
- [x] 6 Drivers and licenses — encrypted uploads, Customers list + Driver approval (Figma 172:7594 / 172:8064), 30-second reveal with view log, approve / new photo / reject emails, `licenses:purge` daily
- [x] 7 Agreements and signatures — agreement made when a booking is paid; Agreements list / detail / simple contract / every-field view (Figma Operations); counter iPad signing (initial 10 terms, 4 acknowledgements, drawn signature, clerk added automatically); online signing from a signed email link (step 6 "Agreement"); 4-page PDF with content hash, kept privately; void and reissue (managers); email a copy. Paper items 1–36 covered by tests; 37–43 come with the Phase 8 inspection
- [ ] 8 Inspections (iPad, 5 steps)
- [ ] 9 Deposits and refunds
- [ ] 10 Manage My Booking
- [ ] 11 Admin operations
- [ ] 12 Emails, PDFs and reports
- [ ] 13 Hardening and launch prep

## Blocked / questions for Vadim

- HEIC photos: the server has GD only (no Imagick), so uploads accept JPG/PNG/WebP. iPhones convert to JPEG automatically when the page doesn't accept HEIC.
- "Back of license required" is enforced for licenses not issued in Florida (we can't detect a barcode). Confirm.
- **Agreement wording needs the owner's lawyer.** The 10 terms are the short Figma summaries, marked "Needs client approval" and v2026.1. In production the PDF refuses to generate until the template and the money rules on it (taxes, deposit, fuel, mileage, late, damage) are approved. Send us the exact paper wording to put in.
- **Rule 24 (when renters sign)** is not set yet. Until it is, both the emailed link and the counter iPad work. Choosing "at the counter" turns the link off.
- The paper form's Maryland note is left off (Florida only). Odometer and fuel out show "Filled in at pickup" until the Phase 8 inspection.
