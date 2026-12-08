<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Agreements\AgreementHash;
use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Agreements\SignatureCapture;
use App\Domain\Agreements\SignatureVault;
use App\Domain\Customers\RenterInsurance;
use App\Domain\Settings\Policy;
use App\Enums\AgreementStatus;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use App\Enums\StaffPermission;
use App\Jobs\GenerateAgreementPdf;
use App\Models\Agreement;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\Signature;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The renter initials all 10 terms, ticks the four acknowledgements and signs.
 *
 * At the counter (iPad) the signed-in staff member is the rental clerk and is added
 * for them. Online, the clerk countersigns at pickup (CountersignAgreement).
 *
 * The page-1 data and the exact terms are frozen and hashed now; every signature row
 * carries that hash, so the PDF can prove what was on screen.
 */
final class SignAgreement
{
    public function __construct(
        private AgreementSnapshot $snapshot,
        private SignatureVault $vault,
        private Policy $policy,
    ) {}

    public function run(Agreement $agreement, SignatureCapture $capture, SignatureChannel $channel, ?User $staff = null): Agreement
    {
        if ($channel === SignatureChannel::IpadCounter && ! $staff?->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException;
        }
        if ($channel === SignatureChannel::Online && ! SendAgreementForSignature::onlineSigningAllowed($this->policy)) {
            throw new LogicException('Renters sign at the counter (Policy 24).');
        }

        $template = $agreement->template;
        $termKeys = array_map(fn (array $t) => 'term_'.$t['number'], $template->terms());
        $this->validate($capture, $termKeys, array_keys($template->acknowledgements()));
        $png = $this->vault->decode($capture->imageDataUrl);

        return DB::transaction(function () use ($agreement, $capture, $channel, $staff, $template, $termKeys, $png) {
            /** @var Agreement $locked */
            $locked = Agreement::query()->whereKey($agreement->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new LogicException('This agreement is already signed or was voided.');
            }
            /** @var Reservation $reservation */
            $reservation = $locked->reservation()->firstOrFail();
            if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
                throw new LogicException('This booking is not active.');
            }

            if (($insurance = RenterInsurance::problem($reservation)) !== null) {
                throw new LogicException($insurance);
            }
            $data = $this->snapshot->build($reservation, $locked->version);
            if ($staff !== null && $channel === SignatureChannel::IpadCounter) {
                $data['signoff']['clerk'] = $staff->name;
            }
            $terms = json_encode($template->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $hash = AgreementHash::of($data, $terms);
            $now = CarbonImmutable::now();
            $renterDriver = $reservation->drivers()->wherePivot('role', 'primary')->first();

            $base = [
                'customer_id' => $reservation->customer_id,
                'driver_id' => $renterDriver instanceof Driver ? $renterDriver->id : null,
                'channel' => $channel,
                'signed_at' => $now,
                'ip' => $capture->ip,
                'user_agent' => $capture->userAgent !== null ? mb_substr($capture->userAgent, 0, 500) : null,
                'device_label' => $capture->deviceLabel,
                'document_hash' => $hash,
                'consent_text' => $template->body['consent_text'],
            ];

            /** @var Signature $initials */
            $initials = $locked->signatures()->create($base + [
                'role' => SignatureRole::Renter, 'kind' => 'initials', 'signer_name' => mb_strtoupper(trim($capture->initials)),
            ]);
            foreach ([...$termKeys, ...$capture->acknowledged] as $key) {
                $locked->initials()->create([
                    'term_key' => $key,
                    'signature_id' => $initials->id,
                    'initialed_at' => $this->tapTime($capture->initialedAt[$key] ?? null, $now),
                ]);
            }
            $locked->signatures()->create($base + [
                'role' => SignatureRole::Renter, 'kind' => 'full', 'signer_name' => trim($capture->signerName),
                'image_path' => $this->vault->store($png),
            ]);
            if ($staff !== null && $channel === SignatureChannel::IpadCounter) {
                $locked->signatures()->create(array_merge($base, [
                    'role' => SignatureRole::Staff, 'kind' => 'full', 'signer_name' => $staff->name,
                    'customer_id' => null, 'driver_id' => null, 'user_id' => $staff->id,
                    'consent_text' => 'Rental clerk, signed in as '.$staff->email.'.',
                ]));
            }

            $locked->update([
                'status' => AgreementStatus::Signed,
                'signed_at' => $now,
                'signed_channel' => $channel,
                'data_snapshot' => $data,
                'terms_snapshot' => $terms,
                'content_hash' => $hash,
                'opened_at' => $locked->opened_at ?? $now,
            ]);

            GenerateAgreementPdf::dispatch($locked->id, $staff?->id)->afterCommit();

            return $locked;
        });
    }

    /**
     * @param  list<string>  $termKeys
     * @param  list<string>  $ackKeys
     */
    private function validate(SignatureCapture $c, array $termKeys, array $ackKeys): void
    {
        $errors = [];
        if (mb_strlen(trim($c->signerName)) < 2 || mb_strlen($c->signerName) > 120) {
            $errors['signerName'] = 'Type your full name.';
        }
        if (! preg_match('/^\p{L}{1,4}$/u', trim($c->initials))) {
            $errors['initials'] = 'Type your initials (letters only).';
        }
        $missing = array_diff($termKeys, array_keys(array_filter($c->initialedAt)));
        if ($missing !== []) {
            $errors['terms'] = 'Initial every section ('.count($missing).' left).';
        }
        if (array_diff($ackKeys, $c->acknowledged) !== [] || array_diff($c->acknowledged, $ackKeys) !== []) {
            $errors['acknowledged'] = 'Tick each statement to agree.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The time the box was tapped, trusted only if it falls in the last 12 hours. */
    private function tapTime(?string $iso, CarbonImmutable $now): CarbonImmutable
    {
        try {
            $t = $iso ? CarbonImmutable::parse($iso) : $now;
        } catch (\Throwable) {
            return $now;
        }

        return $t->betweenIncluded($now->subHours(12), $now) ? $t : $now;
    }
}
