# Admin navigation report: from any booking number to everything about it

Date: 2026-12-08 · Stripe TEST mode · local QA database (`coastal_ride_test`, fictional data from `QaSeeder`)

Goal: staff can go from any booking number to everything related to it (customer, car, money, inspections, documents, emails, activity) and back again, and every screen tells the same story about the booking. The visual design is unchanged: everything new uses the existing workspace cards, links and buttons.

## How it was checked

| Check | Where | Result |
| --- | --- | --- |
| Pest, all tests | `php artisan test --compact` | **669 passed** |
| Links back to the booking (17 tests) | `tests/Feature/Navigation/BookingLinksTest.php` | pass |
| Booking hub (9 + 3 tests) | `BookingHubTest.php`, `HubShortcutsTest.php` | pass |
| Global search (6) | `GlobalSearchTest.php` | pass |
| Documents library (10) and email copies (1) | `tests/Feature/Documents/DocumentLibraryTest.php`, `EmailLogHtmlTest.php` | pass |
| Data consistency (5) | `tests/Feature/Navigation/DataConsistencyTest.php` | pass |
| Rate limits (3) | `tests/Feature/Navigation/RateLimitsTest.php` | pass |
| Browser click-through as **owner** and as **counter staff** (12 tests, plus setup) | `tests/e2e/navigation.spec.ts` (`npx playwright test --project=navigation`) | **12 passed**: no dead links, no 403/404/500, no missing PDFs |
| The whole browser suite (website, booking, admin desktop and iPad, flows, documents, navigation) | `npx playwright test` | **120 passed, 0 failed, 0 flaky**, 4 skipped on purpose (29.8 min; see `qa/QA-REPORT.md`) |

### What the click-through does, for each role

1. Creates a phone booking in **New reservation**, on the first dates with a car free (earlier specs book cars out). Before it starts, the spec puts back any system setting that an earlier spec reopened.
2. Finds it again by its number in the reservations list and in global search (typed as `#CR-…`).
3. Opens **every link on the booking** and checks each one:
   - Admin pages must load and lead back to the booking.
   - PDFs must be real PDFs (`%PDF-`, `application/pdf`, 200).
   - Photos must be images.
   - Stripe links must go to the **test** dashboard (`/test/payments/pi_…`, `/test/refunds/re_…`).
4. Takes the booking through the counter:
   - assign a car and approve the license
   - **$100 on Visa 4242** and **$100 on Mastercard 4444**, as part-payments on the counter iPad (real Stripe test payments, confirmed by the webhook)
   - the rest in **cash**
   - sign on the iPad
   - **check the names on both cards**
   - the pickup inspection
5. Returns the car with a full return inspection.
6. Refunds $10 of a card payment. Counter staff have no Refund action (spec I4), so the owner does it.
7. Opens every link again after the trip, finds every PDF of the booking in the **Documents** library by its number, and opens an **email preview**.

Screenshots of each step: `qa/navigation/owner/` and `qa/navigation/staff/`. They are not committed; re-create them with the command above.

## What was broken, and what was fixed

Each fix was made test-first: a failing test, then the fix, then the suite, then a commit.

| # | What was broken | Fix | Commit |
| --- | --- | --- | --- |
| 1 | Booking numbers on most admin pages, alerts and notifications were plain text with no way back to the booking. The vehicle page always said "No upcoming bookings". | One `x-booking-link` component used on: dashboard, reservations, calendar, payments rows, inspections, agreements, customer page, vehicle page (real upcoming and past bookings, inspections, damage history), staff alerts and notices. | `b67d6eb` |
| 2 | Global search missed `#CR-…` (with the #), Stripe payment IDs and customer names. | Searches number (with or without #), name, email, phone, plate, unit number, Stripe payment intent and charge ID. | `ce0ff0c` |
| 3 | No way to find a PDF across bookings. A PDF whose file was lost opened blank. | New **Documents** library: type, customer, booking and date filters; search by booking number; View and Download through signed, permission-checked routes on private storage. A missing file is rebuilt from its record, saved back and logged. Each document now records its booking (`documents.reservation_id`). | `8d2ad1e` |
| 4 | The booking workspace showed no payments list, inspections, documents, sent emails or activity. | **Booking hub** on the workspace. Header: number, status, balance. **Take action**: Pay on this iPad, Send pay link, Record cash, Start pickup, Start return, Refund, Cancel. Sections: payments, refunds and deposit (amount, method, last 4, who, when, receipt PDF, View in Stripe); inspections (photos, PDF, damage); documents (View, Download, Email to renter, Regenerate); emails sent (status, and click to see the email as sent); activity log. | `f486c33` |
| 5 | The customer page had no payments; the office copy of the agreement email had no link to the booking. | Payments card on the customer page; "Open booking" button in the office email. | `65ba3b8` |
| 6 | Found by the click-through: the new Take action menu turned the next-step **Start check-out** button into a small menu link called "Start pickup" (one Filament action instance per name). | The menu now uses its own copies of the actions. The next-step button looks and reads as before. | `0861b34` |
| 7 | Found by the click-through: **Record cash** from the menu opened a bare form with no balance and a "Submit" button. | Same fix: full copies, not proxies. | `2f57b8a` |
| 8 | Found by the click-through: **Open Payments & deposits** and **Refund** on a booking opened the whole unfiltered Payments list (Filament 5 reads `?search=`, the links sent `?tableSearch=`). | Links fixed. A list filtered to a booking with no payments yet shows **Back to booking #…**. | `34a0e90` |
| 9 | Found by the click-through: after opening a booking a few times, the next **inspection photo failed to upload** ("The shot failed to upload"). Laravel's plain `throttle:N,1` keeps one counter per user across all routes, so hub thumbnails, PDFs and license images used up Livewire's 60 uploads a minute. | Each kind of file has its own named limiter (license images, documents, inspection photos, uploads). | `e515db6` |
| 10 | Found by the click-through: inspection photos stopped loading (429) when staff clicked quickly between a booking, its inspections and the car (16 thumbnails a page, signed URLs that cannot be cached, 240 a minute). | 600 a minute for signed, staff-only photo thumbnails. | `f5f1eb5` |
| 11 | Found by the admin record-page check: some thumbnails failed with a **500**. Rate-limit counters were in the database cache, and a page loading many photos at once deadlocked MySQL on the same cache row. | Rate-limit counters have their own file store (`config/cache.php` → `limiter`). | `fb6ed22` |
| 12 | Caused by fix 11: Pest and a running QA server shared those counter files and locked each other out of login. | Tests keep counters in memory (`CACHE_LIMITER_STORE=array` in `phpunit.xml`). | `a49af1f` |
| 13 | Found by the full browser run: **Manage My Booking** said "code sent" but sent none when the renter's last code had just been used (e.g. on another device); they were stuck for a minute. | The one-minute resend wait now applies only while a code is still unused. | `9fb3df1` |

### Data consistency (`DataConsistencyTest.php`)

- **Balance = total − payments + refunds.** It is the same on the booking, the receipt PDF, the dashboard ("$X still to pay"), the workspace header and Manage My Booking. This was checked after a card payment, an extra charge, a Stripe webhook, a second card (split), cash and a refund. No inconsistency was found.
- **Paid / unpaid** changes everywhere at the same moment (`ReservationProgress::isPaid()`, dashboard item, workspace, Manage My Booking).
- **A car's availability, its bookings and the calendar agree**, before and after cancelling.
- **Cancelling leaves nothing loose:**
  - no payments, deposits or documents without a booking
  - no open holds, held deposits or to-do delivery jobs
  - no calendar bar
- **Deleting:** bookings are only soft-deleted. The database refuses a hard delete while payments, deposits, refunds or agreements point at it, and the admin has no delete action.

## Still missing, or for the client to decide

- **"Manage My Booking admin view"** doesn't exist as a separate screen. Staff open the renter's own Manage My Booking page through **Pay on this iPad** (signed link). A read-only staff view of it was not built.
- **Delivery schedule:** there is no separate page. Delivery and collection jobs are on the dashboard schedule and in the booking hub, both linked to the booking.
- **Refund** in the booking's Take action menu opens Payments & deposits filtered to the booking; there is no inline refund form on the hub. Counter staff cannot refund: spec I4 marks this "Needs client approval".
- **A refund makes the booking show "$X due" again.** Example: $10 back on a paid booking gives "$10.00 due", and the dashboard asks staff to collect it. That follows the formula total − payments + refunds. If a refund should count as a discount (lowering the total), the client needs to decide; nothing was changed.
- **Email previews** exist only for emails sent after this change: older log entries kept no copy of the email.
- **Stripe test account name** shows as "Destinblooms sandbox" on the Stripe payment form. Rename it in the Stripe dashboard (Settings › Business) before going live.
- **Activity log** entries show field names as stored (e.g. `balance cents: 1000`). Friendlier wording is a possible follow-up.
- On the home page at 1024 px, the search form's "Vehicle Type" field wraps onto two lines. Seen, not fixed (outside this task).
