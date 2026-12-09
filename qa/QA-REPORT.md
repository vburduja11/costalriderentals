# QA report

Date: 2026-12-08 · Local only (nothing deployed) · Stripe TEST keys · fictional data only (`QaSeeder`, `coastal_ride_test` database)

## Summary

- **Browser suite (Playwright): 120 passed, 0 failed, 0 flaky, 4 skipped** (skipped on purpose: they run on one screen size only). The full run took 29.8 minutes, and **no test hung**: every test finished inside its own time limit.
- **Pest: 669 of 669 passed.**
- **Static checks** (`qa/static-checks.txt`):
  - Pint clean
  - Larastan 0 errors
  - production build OK
  - 89 routes, all resolve
  - `composer audit` and `npm audit` find no vulnerabilities
- **Gallery** of every screenshot, PDF page, email and Figma reference: `node qa/build-gallery.mjs` writes `qa/index.html`. The images are local and not committed.
- The admin navigation work (booking hub, links back to bookings, documents library, consistency checks) has its own report: **`qa/NAVIGATION-REPORT.md`**.

## What each project covers

| Project | Screen | Tests | Result |
| --- | --- | --- | --- |
| setup | n/a | fresh QA database, owner and staff logins | 3 passed |
| desktop | 1440 × 900 | every website page (layout, accessibility, links), forms, the full online booking with Stripe test cards and 3-D Secure, Manage My Booking, split payment | 33 passed |
| ipad | 1024 × 768 | every website page | 26 passed, 1 skipped |
| mobile | 390 × 844 | every website page, the booking journey | 27 passed, 3 skipped |
| admin-desktop | 1440 × 900 | every admin page and record page, as owner and as staff; counter flows: phone booking, pay link, cash, iPad payment, signing, inspections, deposit, refund, owner override | 11 passed |
| admin-ipad | 1024 × 768 | every admin page and record page, as owner and as staff | 5 passed |
| documents | n/a | every PDF and every email (600 px and 375 px) | 3 passed |
| navigation | 1440 × 900 | booking hub click-through, as owner and as staff | 12 passed |

## Fixed during this pass

Each fix has a test and its own `fix:` commit. The admin navigation fixes are listed in `qa/NAVIGATION-REPORT.md`.

- Agreement PDF: page 1 spilled onto a second page. The empty optional section 2 is now hidden, and the "Signed · renter copy" chip is no longer cut off.
- Website: the call-to-action banner and the page header band (About, FAQ, Contact, policies) took up most of the screen. Both are now compact.
- Home hero: the trust row wrapped and the address strip covered it (1024–1920 px). The slogan was cut off below 1400 px.
- Manage My Booking said "code sent" but sent none when the last code had just been used.
- Inspection photos could fail to upload or load after staff opened a few bookings (shared rate-limit counter), and a few failed with a server error when many loaded at once (database cache deadlock).

## Open items and questions for the client

| Area | What | Suggested next step |
| --- | --- | --- |
| Website, 404 page | Unbranded "Not found" page with no links back to the site (all screen sizes). | Add a branded 404 with the header, a short message and links home and to the cars. |
| Admin, accessibility | Filament's dropdown buttons (user menu, table filters, Take action/Edit) have an accessible name that doesn't include their visible text (axe "label-content-name-mismatch", 86 notes across admin pages on desktop and iPad). | Add matching `aria-label`s, or accept it as Filament's own markup. |
| Admin, accessibility | Fleet › Car types: the empty "Min driver age" placeholder ("—") is too pale (colour contrast). | Darker placeholder colour. |
| Website at 1024 px | The home search form's "Vehicle Type" field wraps onto two lines. | Shorter label or a narrower layout at that width. |
| Money rule | A refund on a paid booking shows that amount as "due" again (total − payments + refunds). | The client decides: should a refund count as a discount instead? |
| Refunds by counter staff | Not allowed: spec I4 marks this "Needs client approval". | Client decision. |
| Stripe | The test account's display name is "Destinblooms sandbox", shown on the card form. | Rename the account in the Stripe dashboard before going live. |
| Settings | Prices, deposits, taxes and fees the client hasn't set stay "Needs client approval" placeholders. | Client to review on Settings › Setup. |

## How to run it again

```sh
npm run build                      # admin theme and site CSS
php artisan test --compact         # Pest (coastal_ride_testing database)
npx playwright test                # Playwright: fresh coastal_ride_test database, ~30 min
node qa/build-gallery.mjs          # qa/index.html
```
