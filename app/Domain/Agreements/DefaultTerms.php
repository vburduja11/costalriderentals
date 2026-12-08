<?php

namespace App\Domain\Agreements;

use App\Models\AgreementTemplate;

/**
 * Version 1 of the agreement terms, from Figma "Terms (paper page 2)" (184:11012).
 *
 * These are the plain-language summaries from the design, not legal text. Terms 1–4
 * are marked "Policy pending" because their wording depends on open rules; the whole
 * template stays "Needs client approval" until the owner (and their lawyer) approve it
 * in Settings › Agreement terms. Real wording from the photographed paper form is never copied.
 */
final class DefaultTerms
{
    public const VERSION = '2026.1';

    /** @return array{terms: list<array{number: int, title: string, summary: string, body: string, pending: bool}>, acknowledgements: list<array{key: string, text: string}>, florida_note: string, law_enforcement_notice: string, estimate_note: string, consent_text: string} */
    public static function body(): array
    {
        $term = fn (int $n, string $title, string $summary, bool $pending = false) => [
            'number' => $n, 'title' => $title, 'summary' => $summary, 'body' => $summary, 'pending' => $pending,
        ];

        return [
            'terms' => [
                $term(1, 'Drivers', 'Only the renter and listed drivers who meet the minimum age may drive.', true),
                $term(2, 'Prohibited use', 'No paid rides, racing, leaving the U.S. without permission, unlisted drivers, breaking the law, drunk or drugged driving, pushing or towing, keys left in car, driving with warning lights, hazardous cargo, overloading, low-clearance or off-road driving, unsecured cargo. No subrenting.', true),
                $term(3, 'Return of vehicle', 'Return to our address on the due date with all parts and accessories. Late or wrong-place returns end permission and insurance; we may repossess.', true),
                $term(4, 'Amounts due', 'Time and mileage, minimum rate, refuel charge, taxes, fines, tolls, tickets, impound and towing, collection and legal costs, and damage while rented.', true),
                $term(5, 'Vehicle insurance', "We provide only state-minimum liability, after the renter's own insurance. Extra coverages rejected where the law allows."),
                $term(6, 'Indemnity', 'Renter covers claims, losses and fines that come from their use of the car.'),
                $term(7, 'No agency', 'Drivers are not our employees or agents.'),
                $term(8, 'Repairs', 'No repairs or liens without our OK. Renter pays for unapproved repairs.'),
                $term(9, 'Accidents', 'Report any accident right away and send us all papers. Cooperate with us and our insurer.'),
                $term(10, 'Credit charges', 'If charges are billed to someone else, the renter is still responsible.'),
            ],
            // Figma "Sign-off" (184:10969): the four acknowledgements on the paper form.
            // A list, so the order survives MySQL's JSON type (which re-sorts object keys).
            'acknowledgements' => [
                ['key' => 'ack_read_terms', 'text' => 'I have read both sides of this agreement and agree to the terms.'],
                ['key' => 'ack_card_charges', 'text' => 'I authorize charges to my card for amounts due under this agreement.'],
                ['key' => 'ack_not_returned', 'text' => 'I understand I may be prosecuted if the car is not returned when due.'],
                ['key' => 'ack_warnings', 'text' => 'I have read the warnings: report accidents right away, I pay traffic tickets, and only minimum liability insurance is provided, on an excess basis.'],
            ],
            'florida_note' => "Florida: the renter's own liability and PIP insurance is primary (FS 324.021(7) and 627.736).",
            'law_enforcement_notice' => 'Attention law enforcement: if this auto is stopped and the driver is not on this agreement, consider it stolen and call our rental office.',
            'estimate_note' => 'The price is an estimate for the agreed dates. Extensions add cost.',
            'consent_text' => 'I agree to sign this rental agreement electronically. My electronic initials and signature count the same as signing on paper.',
        ];
    }

    /** The active template, installing version 1 (unapproved) the first time. */
    public static function ensureActive(): AgreementTemplate
    {
        return AgreementTemplate::active() ?? AgreementTemplate::query()->firstOrCreate(
            ['version' => self::VERSION],
            ['title' => 'Rental agreement', 'body' => self::body(), 'is_active' => true],
        );
    }
}
