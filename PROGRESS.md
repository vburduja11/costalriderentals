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
- [ ] 7 Agreements and signatures
- [ ] 8 Inspections (iPad, 5 steps)
- [ ] 9 Deposits and refunds
- [ ] 10 Manage My Booking
- [ ] 11 Admin operations
- [ ] 12 Emails, PDFs and reports
- [ ] 13 Hardening and launch prep

## Blocked / questions for Vadim

- HEIC photos: the server has GD only (no Imagick), so uploads accept JPG/PNG/WebP. iPhones convert to JPEG automatically when the page doesn't accept HEIC.
- "Back of license required" is enforced for licenses not issued in Florida (we can't detect a barcode). Confirm.
