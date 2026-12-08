# Coastal Ride Rentals — build progress

## Update (Dec 8, 2026): payment rules at the counter

Each item was built test-first and committed separately (`git log --oneline`). All 578 Pest tests pass; Pint, Larastan and the build are clean. Stripe is still the only payment provider.

1. **No pickup until paid.** The check-out can't start while the booking balance is above $0. The booking shows "Balance $X due" with Pay on this iPad, Send pay link and Record cash payment.
   - **Owner override:** "Start pickup anyway" needs a reason. Who, when, the amount owed and the reason are saved on the booking, logged, and shown on the booking page. It only covers that amount; if the balance grows, pickup is blocked again.
   - Staff never see the override.
2. **Cash at the counter (rule 12 "Take cash at the counter", off by default).** Only the owner can turn it on, because turning it on needs the owner's approval.
   - **Recording cash:** amount up to the balance, received by the current user, optional note. The receipt PDF says "Paid in cash" and is emailed to the renter.
   - **Unpaid online bookings:** cash confirms one only for the full total.
   - **Mistakes:** only the owner can edit or void a cash payment (on Payments). A void needs a reason, is logged, and is left out of reports.
3. **Split the balance across cards.** Manage My Booking and "Pay on this iPad" have "Pay part of the balance": any amount from $1 up to the balance.
   - Each card is its own Stripe PaymentIntent, with its own receipt. A receipt lists every payment on the booking with card brand and last 4.
   - The booking counts as paid at $0. The webhook is idempotent and locks the booking row; if two payments land together and pay too much, the extra is put on Refunds to send for the card that went over.
   - Online checkout is unchanged: one card for the full total.
4. **Deposit on another card.** "Use another card for the deposit" opens a Stripe card form on the iPad (a hold, not a charge). Once the hold is on, the booking-card hold is released.
   - Keep, release and refund work on whichever card holds the deposit, and long-rental renewals use that card.
   - **Card-name check:** if more than one card was used (payments or deposit), staff must tick "Every card is in the renter's or a listed driver's name" before the pickup starts.
- **Fixes:**
  - Next-step buttons on a booking waiting for online payment did nothing; Send pay link and Pay on this iPad now work there.
  - Saving rule 12 returned 404 because new settings never reached an existing database. A migration now syncs them.
  - The license issuing state is a dropdown of the US states, DC and "Outside the U.S.".
- **Renter's own insurance is required:** provider, policy number and expiration date (valid through the return). It's asked online and on phone bookings, staff can add it on the booking, and signing and pickup wait for it.
- **Agreement copies:** after pickup and after return, the agreement PDF is rebuilt with a "Vehicle handover" page (photos, mileage, fuel, damage). The renter and the business email (Settings › Business) each get a copy. The renter can also download it from Manage My Booking.
- **Hosting:** PDFs and emails run on the queue. The scheduler processes the queue every minute, so ChimiCloud needs only the usual cron line: `* * * * * php /path/to/artisan schedule:run`. Locally, run `php artisan schedule:work` (or `composer dev`) next to `php artisan serve`.
- **Awaiting client decision: Stripe Terminal card reader** (tap, chip or Apple Pay at the counter). Not built. It needs a reader the client buys (about $60–$250) and is a bigger piece of work.

## Update (Dec 8, 2026): full payment, the owner's legal terms, demo approval

- **Full payment only (owner decision).** The "pay part now" option is gone. Customers pay the full rental total when they book; the security deposit stays separate. Rule 12 records the decision; the part-payment settings, FAQ answer and tests were removed.
- **Agreement terms version 2026.2.** These use the wording of the owner's own paper rental agreement (page 2, Rev. Sept 24, 2013), plus page 1's Florida note, law-enforcement notice, warnings and the 30-day limit.
  - The Maryland note is left out (Florida only).
  - The signing screen shows a short summary of each term with "Read the full term". The PDF prints the full wording (now 5 pages).
  - No customer details from the photographed form were copied anywhere.
- **Demo approval.** `php artisan demo:approve-all` approves all 27 rules and the agreement terms as the owner, using the sample answers from the demo seeder (several come from the paper form: $2/day surcharge, 7% sales tax, minimum age 21, 30-day maximum).
  - The demo seeder runs it automatically when an owner login exists.
  - It never runs in production; on the live site the owner approves each rule in Settings.
  - The local dev database is approved now.
- **ID details on the agreement.** Date of birth, driver's license number and the insurance policy number now print in full, as on the paper form; signed agreements keep what was signed.
  - In the driver check on the customer page, staff type the license number from the card; it is stored encrypted. "Show for 30 sec" reveals the date of birth and license number, and every look is logged.
  - Phone and walk-in bookings now ask for the renter's home address, and a returning renter's new address is saved.
- **Questions for the owner before going live:**
  1. Is "Destiny Car Sales, Inc." the legal entity to name on the agreement?
  2. Is the printed agreement a purchased form, and may its wording be reused? Have a Florida lawyer review version 2026.2.
  3. Phone and walk-in bookings are still confirmed without payment. Should staff take full payment for those too?
  4. Confirm the real demo values: deposits, extras prices, delivery prices, the under-25 fee, mileage and late fees.

## ☀️ Morning summary (Dec 8, 2026)

**What got built overnight:** all 14 phases of the Notion build plan (0–13), one local commit each (`git log --oneline`), not pushed or deployed.
- **Customer site:** homepage, fleet pages, About / FAQ / Contact, a 5-step booking flow (search, extras, drivers with license photos, review, Stripe payment), a confirmation page and Manage My Booking (change dates, extend, add extras or drivers, pay the balance, sign online, cancel).
- **Admin (Filament, built for the iPad):**
  - dashboard, reservations and the per-booking workspace, calendar and the Counter page
  - customers and driver approval, agreements with drawn signatures, the 5-step inspection wizard
  - payments, deposits and refunds, reports, and settings for the 27 business rules
- **Emails and documents:** customer emails with PDFs attached (confirmation, receipt, deposit, charges, release, refund, agreement, inspection), pickup reminders and an email log.
- **Hardening:** security headers, retention jobs, encrypted nightly backups, Owner-only customer data export / removal, a lock button on the counter iPad, accessibility fixes. **LAUNCH.md** is the go-live checklist.
- **Rules kept:**
  - Florida only, America/Chicago time.
  - Stripe is the only paid service. Stripe test keys only.
  - Every price, deposit, tax or fee the client hasn't set is a placeholder marked "Needs client approval" in Settings.
  - License photos are encrypted on the private disk.
  - Sample data is fictional.

**Test status:** 535 / 535 Pest tests pass, including the browser tests (Playwright) and the accessibility checks. Pint is clean, Larastan reports no errors, `npm run build` works, and `composer audit` / `npm audit` find nothing.

**Run it locally:**
1. `docker start coastal-ride-mysql` (MySQL on port 3307; `.env` already points at it).
2. To start from a clean database: `php artisan migrate:fresh --seed && php artisan zips:import && php artisan db:seed --class=DemoSeeder` (fictional sample fleet, bookings and "today" data).
3. `php artisan staff:create --name="Vadim" --email=you@example.com --role=owner` (needed: the dev database was reset).
4. `composer run dev` (web server, queue worker, logs and Vite together), or `npm run build` then `php artisan serve`.
5. Open http://localhost:8000 for the site and http://localhost:8000/admin for staff.
6. For payments, put Stripe **test** keys in `.env` (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`), then run `stripe listen --forward-to localhost:8000/stripe/webhook`. Test card: 4242 4242 4242 4242.
7. Emails go to `storage/logs/laravel.log` (`MAIL_MAILER=log`). Scheduled jobs: `php artisan schedule:work`.
8. Tests: `php artisan test`. Run them one after another, not with `--parallel`, because the database user can't create databases.

**Most important open questions** (the full list is under "Blocked / questions for Vadim" below):
1. The client must answer and approve the **27 business rules**. Prices, the deposit, fees, taxes, the cancellation refund and retention all show "Needs client approval" until then.
2. A lawyer must review the **agreement wording**. The agreement PDF won't generate in production until it's approved.
3. Which **staff charges are taxed** under Florida sales tax? I also need the **seller tax ID**.
4. **Staff emails and Stripe disputes** aren't built; staff alerts appear only in the admin bell. Who should get staff emails?
5. Customers get their Manage My Booking code **by email only**. SMS would need a paid service.
6. **Backup restore test:** run it on the server, because this Mac has no `mysqldump`.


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
- [x] 8 Inspections — pickup inspection put on the list when a booking is paid, return when the car goes out; Inspections list (Figma 167:6059) with To do today / Damage to review tabs; 5-step iPad wizard (photos, miles & fuel, quick check, damage, sign; resumes after closing); return step compares each photo with pickup (210:10952); office review with pickup vs return photos, damage charges and "Add these charges"; 2-page inspection PDF (paper page 3, items 37–43); car goes out only with a signed agreement and an approved driver; photos on the private disk behind 10-minute signed links. iPad browser test covers check-out and check-in
- [x] 9 Deposits and refunds — security deposit hold on the card saved at booking (Stripe manual capture, off session); keep part or all for what is owed, or release; long-rental renewal (rule 10) and automatic release after a clean, paid return (rule 11) via the hourly `deposits:check`; refunds go on a "Refunds to send" list and are sent back to the card (split over payments, safe to press twice, webhook updates); refund amounts from rules 7 and 23 when approved; Payments & deposits screen (Figma 173:8561) with tiles, rules note, tabs, Review / Send refund / Refund buttons and CSV export. Nothing moves money by itself while rules 8–11 are unapproved; only managers and the owner can move money
- [x] 10 Manage My Booking — /manage: booking number + email or mobile → 6-digit code by email (10 min, 5 tries, 1-minute resend, hashed) or a signed 7-day link in every email; dashboard (Figma MB-02) with progress strip, trip, drivers, extras, payments & deposit, documents; change dates and extend (re-priced from today's rules, availability re-checked, the car is changed only after the difference is paid, shorter trips refunded via "Refunds to send"), add equipment, add a driver with license photos (private encrypted store, staff approval), new license photo when staff ask, pay the balance (Stripe Payment Element), sign online, cancel showing the rule 23 refund first. Desktop and phone browser tests
- [x] 11 Admin operations — "staff can run a full day". Dashboard (Figma 175:9332): greeting, Next up card with Start check-out / Call, tiles, today's schedule, "Needs you". Reservations list (162:4095) with tabs, search by name / phone / #CR, sidebar sub-pages (Calendar, Today's pickups / returns, Active rentals, Cancellations) and CSV export. Reservation workspace (166:4994): 6-step progress, one "Next step" button (assign car → check license → sign → check out → check in → deposit / refunds), renter / car and trip / money cards, plus assign car, change dates, add charge, pay link, take payment on the iPad, resend confirmation, no-show and cancel. New reservation page for phone and walk-in bookings, with live price and free-car count from the same rules as the website. Calendar (176:9614) by month, week and day, one row per car, drag a booking onto another car of the same type. Counter page for the iPad (154:3712). Delivery / collection jobs are made automatically for delivery addresses, and staff assign a driver and mark them done. Staff bell alerts: new online booking, license waiting, payment failed, deposit hold ending within 48 h (`alerts:deposits`, hourly)
- [x] 12 Emails, PDFs and reports — six booking and money PDFs from Figma "Documents & PDFs" 03/04 (reservation confirmation, invoice & receipt, security deposit receipt, additional charges, deposit release notice, refund receipt), made once and kept on the private disk with their SHA-256, shown on Manage My Booking and the reservation workspace. Customer emails in the 600 px Figma style with plain-text versions and the PDFs attached: booking confirmed (+ .ics calendar file), payment receipt, deposit hold placed, trip complete & deposit released, refund issued, pickup reminder (`reminders:pickup`, every 15 min, time set in Settings › Business details). Every send and failure is logged (no bodies kept) and listed on the workspace "Emails" card. "Send a test email" button in Settings › Business details. Reports page (Figma 174:9384 / 180:9915): money in, rentals (online / phone / walk-in), cars rented out, average rental, money in by week, most popular types, busiest cars, every-car table with costs, cars to watch, CSV download
- [x] 13 Hardening and launch prep (code side) — security headers (CSP for our domain + Stripe + Bunny Fonts, HSTS, nosniff, frame and referrer policies), HTTPS-only cookies in production, proxy trust opt-in; retention jobs (`model:prune` for webhook payloads 90 days, email logs 1 year, expired holds and access codes 1 day; activity log 2 years); nightly encrypted backups of the database and private files (never `.env`), kept 30 days, with a morning health check; Owner-only customer data export / removal; counter iPad Lock button and 10-minute idle lock; accessibility check with axe-core on 14 pages (contrast and markup fixes); `composer audit` / `npm audit` clean. The client and server steps are in **LAUNCH.md**

## Blocked / questions for Vadim
- **Launch needs the client items in LAUNCH.md** (27 rules approved, lawyer-reviewed agreement, retention periods, seller tax ID, off-site backup destination, mail server, Stripe live keys entered by the client).
- **Backup restore test not run here**: this Mac has no `mysqldump`, so `backup:run` was configured and checked by tests but not executed. Run the restore test on the server (steps in LAUNCH.md).
- The counter iPad locks after **10 minutes** without a touch. Tell me if you want a different time.
- Removing a customer's personal data keeps their bookings, payments, invoices and **signed agreement PDFs** (which show their name and license details) for legal / tax records. Confirm with the lawyer.
- **Money PDFs print "Needs client approval"** next to the deposit amount, release timing, cancellation rule and the seller tax ID until they are approved / filled in (Settings). Unlike the agreement, receipts still generate in production, because they record real payments.
- **Staff alerts are in the admin bell only** (new booking, license to review, payment failed, deposit expiring). The spec also lists staff *emails* for these and for Stripe disputes; disputes are not handled yet. Tell me who should get staff emails.
- **Reports count money when it is taken** (card payments and deposit amounts kept, minus refunds sent). "Cars rented out" counts each started 24 hours of a booking. Tell me if your accountant wants it by trip date instead.
- **Pickup reminder** goes 24 hours before pickup by default (a setting, waiting for approval like the others); bookings made within the last hour are skipped since the confirmation just went out.
- **Phone and walk-in bookings are confirmed straight away with the whole amount still to pay.** The renter pays from the emailed pay link / Manage My Booking, or on the counter iPad ("Pay on this iPad"). Tell me if a phone booking should stay "Pending" until paid.
- **Charges staff add (late return, cleaning, fuel, mileage, damage, other) are not taxed** until you confirm which ones Florida sales tax applies to.
- **No-shows:** there is no business rule, so marking a no-show refunds nothing by itself. Staff decide any refund from the workspace.
- Calendar "Day" view (one day by the hour, one row per car) is my own layout: Figma details only Month and Week.
- Delivery jobs can be assigned to any active staff member (there is no separate "driver" role in the spec).
- **Local dev database was reset** (`migrate:fresh --seed` + DemoSeeder) to load the new "today" sample data. Create your login again with `php artisan staff:create --name="Vadim" --email=you@example.com --role=owner`.
- **Manage My Booking codes go by email only.** Figma says "email or phone"; a text message needs a paid SMS service, so the renter may type their mobile to find the booking but the code is emailed. Tell me if you want SMS later.
- **Cancellations while rule 23 is unapproved** show "Refund confirmed by our team" and notify managers to decide the refund. Approved, the refund amount is shown before confirming and goes on "Refunds to send".
- **Date changes go through without staff approval** when the car is free and the difference is paid (Figma notes an "auto-approval" switch; there is no business rule for it yet). Ask if staff should approve changes first.
- No "Manage booking" link in the site header/footer (not in Figma); it is in the confirmation page and emails.
- **Deposits (rules 8–11) are not approved**, so no hold is placed, renewed or released automatically. Managers place, keep and release holds by hand on Payments & deposits. Once approved: rule 9 "at booking" places the hold right after payment; "at pickup" places it when the pickup inspection starts and stops the car going out if the card declines.
- **Rule 10 "charge it, then refund"** is not automated yet (only "place the hold again" is). Confirm which one you want before building it.
- **Counter staff can't keep, release or refund** (spec: "Needs client approval"). They can see the Payments screen.
- **"Send pay link" and "Take a payment"** from the Figma Payments screen come with Manage My Booking (phase 10) and admin operations (phase 11). Receipts (PDF) are phase 12.
- Demo payments use made-up Stripe ids (`pi_sample_…`); pressing a money button on them shows Stripe's "No such payment_intent". Real test-mode bookings work end to end.

- HEIC photos: the server has GD only (no Imagick), so uploads accept JPG/PNG/WebP. iPhones convert to JPEG automatically when the page doesn't accept HEIC.
- "Back of license required" is enforced for licenses not issued in Florida (we can't detect a barcode). Confirm.
- **Agreement wording needs the owner's lawyer.** The 10 terms are the short Figma summaries, marked "Needs client approval" and v2026.1. In production the PDF refuses to generate until the template and the money rules on it (taxes, deposit, fuel, mileage, late, damage) are approved. Send us the exact paper wording to put in.
- **Rule 24 (when renters sign)** is not set yet. Until it is, both the emailed link and the counter iPad work. Choosing "at the counter" turns the link off.
- The paper form's Maryland note is left off (Florida only). Odometer and fuel out now come from the pickup inspection.
- **Return charges use rules 15–18.** Miles allowed, price per extra mile, refuel fee, late fee and the damage fee are not set yet, so the return review shows "Needs client approval" instead of an amount. Damage is charged from the repair cost staff type in. Return charges are not taxed for now: confirm whether Florida sales tax applies to fuel, mileage and damage charges.
- Demo data adds a sample staff member "Mike D." (mike.d@example.com, inactive, can not log in) who signed the sample inspections.
