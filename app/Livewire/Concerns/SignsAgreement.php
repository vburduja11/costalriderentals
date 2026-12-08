<?php

namespace App\Livewire\Concerns;

use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\AgreementView;
use App\Domain\Agreements\SignatureCapture;
use App\Enums\SignatureChannel;
use App\Models\Agreement;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The signing flow shared by the counter iPad and the online link: 1 hello and initials,
 * 2 initial each of the 10 terms, 3 acknowledgements and signature, 4 done.
 */
trait SignsAgreement
{
    public int $step = 1;

    public string $initials = '';

    /** @var array<string, string> term key => ISO time initialed */
    public array $initialedAt = [];

    /** @var array<string, bool> acknowledgement key => ticked */
    public array $acknowledged = [];

    public string $signerName = '';

    public string $signature = '';

    public ?string $error = null;

    abstract protected function signingAgreement(): Agreement;

    abstract protected function signingChannel(): SignatureChannel;

    abstract protected function signingStaff(): ?User;

    protected function startSigning(): void
    {
        $agreement = $this->signingAgreement();
        $customer = $agreement->reservation->customer;
        $this->signerName = (string) $customer?->fullName();
        $this->initials = mb_strtoupper(mb_substr((string) $customer?->first_name, 0, 1).mb_substr((string) $customer?->last_name, 0, 1));
        $this->step = $agreement->isSigned() ? 4 : 1;
    }

    /** @return array<string, mixed> */
    public function signingTerms(): array
    {
        return app(AgreementView::class)->terms($this->signingAgreement());
    }

    public function startTerms(): void
    {
        $this->validate(['initials' => ['required', 'regex:/^\p{L}{1,4}$/u']], ['initials.regex' => 'Type your initials (letters only).', 'initials.required' => 'Type your initials.']);
        $this->initials = mb_strtoupper($this->initials);
        $this->step = 2;
    }

    public function initial(int $number): void
    {
        $key = 'term_'.$number;
        if (isset($this->initialedAt[$key])) {
            unset($this->initialedAt[$key]);

            return;
        }
        $this->initialedAt[$key] = now()->toIso8601String();
    }

    public function toSignature(): void
    {
        $this->resetErrorBag();
        $left = count($this->signingTerms()['terms']) - count($this->initialedAt);
        if ($left > 0) {
            $this->addError('terms', "Initial every section first ({$left} left).");

            return;
        }
        $this->step = 3;
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function sign(): void
    {
        $this->resetErrorBag();
        $this->error = null;
        try {
            app(SignAgreement::class)->run($this->signingAgreement(), new SignatureCapture(
                signerName: $this->signerName,
                initials: $this->initials,
                initialedAt: $this->initialedAt,
                acknowledged: array_keys(array_filter($this->acknowledged)),
                imageDataUrl: $this->signature,
                ip: request()->ip(),
                userAgent: request()->userAgent(),
                deviceLabel: $this->signingChannel() === SignatureChannel::IpadCounter ? 'Counter iPad' : null,
            ), $this->signingChannel(), $this->signingStaff());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        } catch (LogicException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->signature = '';
        $this->step = 4;
    }
}
