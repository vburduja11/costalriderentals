<?php

namespace App\Domain\Agreements;

use App\Models\AgreementTemplate;
use Illuminate\Support\Facades\DB;

/**
 * The agreement terms. Version 2026.2 uses the wording of the owner's own paper rental agreement
 * (page 2, "Rental Agreement", Rev. September 24, 2013), supplied by the owner in December 2026:
 * Florida only, so the Maryland note is left out; two typos are fixed ("expected" → "excepted",
 * "changes" → "charges"). Each term keeps a plain-language summary for the signing screen;
 * the full wording is the legal text on the PDF. The owner approves the template in Settings.
 */
final class DefaultTerms
{
    public const VERSION = '2026.2';

    /** @return array{terms: list<array{number: int, title: string, summary: string, body: string, pending: bool}>, acknowledgements: list<array{key: string, text: string}>, florida_note: string, law_enforcement_notice: string, estimate_note: string, consent_text: string} */
    public static function body(): array
    {
        $term = fn (int $n, string $title, string $summary, string $body) => [
            'number' => $n, 'title' => $title, 'summary' => $summary, 'body' => $body, 'pending' => false,
        ];

        return [
            'terms' => [
                $term(1, 'Drivers', 'Only the renter and the drivers listed on page 1, at least 21 years old, may drive.',
                    'In no event shall the Vehicle be used, operated or driven by any person other than the Rentee or qualified licensed drivers at least 21 years of age who have Rentor\'s advance permission to use the Vehicle and whose names appear as additional drivers on Page 1 hereof.'),
                $term(2, 'Prohibited use', 'No paid rides, racing, leaving the U.S. without permission, unlisted drivers, breaking the law, drunk or drugged driving, pushing or towing, keys left in the car, driving with warning lights, hazardous cargo, overloading, low clearance or off-road, unsecured cargo. No subrenting.',
                    'The Vehicle shall not be used: 1.) for the transportation of persons for compensation; 2.) in any race, test, or competitive event; 3.) outside the United States without first obtaining Rentor\'s written permission; 4.) by any person not specified in Paragraph 1 above; 5.) in violation of any federal, state, or local laws; 6.) while under the influence of intoxicants or drugs; 7.) to push or tow; 8.) to leave the keys in or not to properly lock up or secure the Vehicle (excluding valet parking); 9.) if further use of the Vehicle would cause damage (i.e. warning light on, flat tire, steam rising from engine); 10.) to carry hazardous or explosive substances; 11.) to transport a total Vehicle and payload weight in excess of the gross Vehicle weight as specified on the Vehicle but the Vehicle payload weight shall not exceed that which is specified on Page 1 hereof; 12.) to drive in or through a structure where there is insufficient clearance, whether of height or width – or off regularly maintained roadways; 13.) to drive Vehicle if cargo is improperly and/or not secured. IN NO EVENT SHALL RENTEE SUBRENT OR RELEASE THE VEHICLE TO ANOTHER PERSON OR CORPORATION. If the Vehicle is obtained from Rentor by fraud or misrepresentation or is obtained or used in furtherance of an illegal purpose, all use of the Vehicle is WITHOUT RENTOR\'S PERMISSION. The foregoing conditions are cumulative and each of them shall apply to every use, operation or driving of the Vehicle.'),
                $term(3, 'Return of vehicle', 'Return the car to our address on the due date with everything it came with. A late or wrong-place return ends permission and insurance, and we may repossess the car.',
                    'This Agreement is one of rental only. The Vehicle is the property of the Rentor and shall be returned to the Rentor\'s address or at a place designated by Rentor and on the date shown on Page 1 or earlier if demanded, together with all tires, tools, accessories, and equipment in the same condition as when received, ordinary wear and tear excepted. Failure to return the Vehicle to the place and on the date as set forth in this Agreement, will terminate the Rentor\'s permission for the Rentee to use the Vehicle and thus will terminate the extension of all insurance coverage herein provided. If the rented Vehicle is returned to Rentor at any place other than that listed herein, Rentee agrees to pay all expenses incurred by Rentor to have the Vehicle returned. Rentor or any of its agents or employees, may peacefully repossess the Vehicle without demand wherever found and terminate this Rental Agreement if the Vehicle is illegally parked, is used in violation of law, or in violation of the Agreement, or was abandoned. Rentor shall not in any way be liable to Rentee for damages resulting from such repossession nor shall it be responsible for the loss or damage to any property of Rentee contained therein.'),
                $term(4, 'Amounts due', 'You pay time and mileage, the rate and charges on page 1, refueling, taxes, fines, tolls, tickets, impound and towing, collection and legal costs, and loss or damage while rented. You agree we may contact you.',
                    'Rentee shall pay Rentor on demand: (a) All time and mileage charges as computed on Page 1 of this Agreement with mileage determined by reading the Vehicle odometer or hubodometer. Rentee shall NOT detach the odometer or hubodometer and shall pay for its repair or replacement if any seal has been broken along with a mileage charge adjustment to the average charge developed from Rentor\'s experience; (b) basic or minimum rate, service and other charges shown on Page 1 hereof; (c) refueling charge if the Vehicle is returned with less fuel than when rented and, as indicated on Page 1 hereof, the rate does not include fuel; (d) all state, use, excise or other tax charges on page 1 hereof, by Rentor as reimbursement for taxes paid. Rentee is responsible for fuel, weight, and road use permits; (e) all fines, fines for toll violations/evasions, penalties, forfeitures, citations, impound fee, towing and storage, court costs and out-of-pocket expenses plus any other cost incurred by Rentor with respect to Rentee\'s use of the Vehicle including parking, traffic, or other violations assessed against Rentor, the Vehicle, or Rentee, unless due to Rentor\'s fault; (f) Rentor\'s costs and expenses including reasonable attorney fees (unless prohibited by law), incurred in collecting any payments due hereunder or in repossessing the Vehicle; (g) Rentor\'s costs and expenses resulting from loss or damage to the Vehicle while on rental, whether or not due to Rentee\'s fault; (h) Rentee gives Rentor permission (direct expressed consent, clear, definite and unequivocal) to contact Rentee using any existing technology (or as otherwise provided or limited by applicable law).'),
                $term(5, 'Vehicle insurance', 'We provide only state-minimum liability, and only after your own insurance is used up. Optional coverages are rejected where the law allows.',
                    'Rentor provides liability coverage for persons using the Vehicle with the permission of the Rentor, as provided for in Paragraph 1 hereof (and not otherwise), in accordance with the provisions of an automobile liability insurance policy with limits equal to the minimum requirements of any applicable state financial responsibility law or other similar law or statute. All coverages afforded under this Agreement are applicable only after all other valid and collectible insurance (whether primary, excess or contingent) has been paid and exhausted to the full limits of all such policies. Unless required by law, the policy does not include No-Fault, Supplemental No-Fault, Uninsured/Underinsured Motorists coverage or other optional coverages, and Rentee hereby rejects such coverage to the extent permitted by law. Where such coverages are required by law, they are provided at the minimum required limits. RENTOR\'S POLICY SHALL NOT PAY: (1) any obligation for which the Rentee or any driver of the Vehicle or the employer of either or any insurance carrier may be held liable under any Worker\'s Compensation or disability benefits or similar law; (2) any obligation assumed by the Rentee or any driver under any expressed or implied contract; (3) any liability of Rentee or any driver, or employer of either, arising while the Vehicle is being used in violation of the terms and provisions of this Agreement; (4) unless otherwise required by law, medical payments required by persons sustaining injuries while riding or alighting from or getting into or on the Vehicle.'),
                $term(6, 'Indemnity', 'You cover claims, losses and fines that come from your use of the car, and we are not responsible for belongings left in it.',
                    'Rentee releases and holds Rentor, its agents and employees, harmless from all claims for loss or damage to any property of Rentee or any other person left in, on, or about the Vehicle, either before or after its return to the Rentor or on Rentor\'s premises without regard to any negligence by Rentor or any of its agents or employees. Rentee shall defend, indemnify and hold harmless Rentor from and against any and all losses, liabilities, damages, injuries, claims, demands, costs and expenses, arising out of the use or possession of the Vehicle including, but not limited to any and all fines, penalties, and forfeitures imposed under any Federal, State, Municipal, or other statute law, ordinance, rule, regulation, or insurance policy provision, and to the extent not covered by insurance any claims of, or liabilities to, third persons arising out of the abandonment, conversion, secretion, concealment, or unauthorized sale of the Vehicle by Rentee or its drivers, agents or employees, or the confiscation of the Vehicle by any governmental authority for illegal or improper use of the Vehicle. Additionally, Rentee shall indemnify and hold Rentor harmless for all loss, liability and expense in excess of the limits of liability provided for herein as a result of bodily injury, death, or property damage arising out of the use or operation of the Vehicle.'),
                $term(7, 'No agency', 'Drivers are not our employees or agents. You are responsible for the car while you have it.',
                    'Neither Rentee nor any other driver of the Vehicle shall be or is deemed to be the agent, servant, or employee of the Rentor for any reason or for any purpose. During the term of this Agreement, Rentee shall completely assume full responsibility for the Vehicle to the public and any regulatory body having jurisdiction.'),
                $term(8, 'Repairs', 'No repairs or liens without our OK. You pay for any repairs you allow.',
                    'Rentee shall not permit any repairs to the Vehicle or suffer any lien to be placed upon it without Rentor\'s consent. Rentee shall be liable for any such repairs.'),
                $term(9, 'Accidents', 'Report any accident right away, send us every paper you receive, and cooperate with us and our insurer.',
                    'Rentee shall immediately report any accident to Rentor and deliver to Rentor or its insurer every process, pleading, notice, or paper of any kind received by Rentee or any driver of the Vehicle relating to any claim, suit or proceeding connected with any accident or event involving the Vehicle. Neither Rentee nor any driver of the Vehicle shall aid or abet the assertion of any such claim, suit or proceeding and shall cooperate fully with Rentor and its insurer in investigating and defending the same.'),
                $term(10, 'Credit charges', 'If charges are billed to someone else, you are still responsible. You authorize card charges for amounts due.',
                    'In the event Rentee directs Rentor to bill charges hereunder to any other person, or organization, such person or organization and Rentee shall be jointly and severally liable for all such charges. RENTEE EXPRESSLY AUTHORIZES RENTOR TO PROCESS A CREDIT CARD VOUCHER, IF ANY, IN HIS OR HER NAME FOR CHARGES MADE HEREUNDER.'),
            ],
            // The four statements above the signature on the paper form (page 1).
            'acknowledgements' => [
                ['key' => 'ack_read_terms', 'text' => 'Rentee has read both sides of this agreement and agrees to the terms and conditions thereof. This rental agreement supersedes any and all previous rental agreements.'],
                ['key' => 'ack_card_charges', 'text' => 'Rentee authorizes Rentor to process a credit card voucher, if any, in Rentee\'s name for charges made hereunder.'],
                ['key' => 'ack_not_returned', 'text' => 'Rentee may be prosecuted if the vehicle is not returned when due back. This agreement should not exceed a 30 day period.'],
                ['key' => 'ack_warnings', 'text' => 'Warning: read carefully all conditions. Report all accidents immediately. You are responsible for all traffic violations. Only minimum liability insurance on an excess basis is provided as stated in the terms.'],
            ],
            'florida_note' => 'Florida Note: The valid and collectible liability insurance and personal injury protection insurance of any authorized rental or leasing driver is primary for limits of liability and personal injury protection coverage required by 324.021(7) and 627.736, Florida Statutes.',
            'law_enforcement_notice' => 'ATTENTION LAW ENFORCEMENT: If this auto is stopped for any reason and the driver is not authorized on this rental agreement, consider this auto stolen. Please impound auto, take necessary action against the driver and call our rental office.',
            'estimate_note' => 'The rental charges are an estimate based on the period of time the Rentee and Rentor agreed to when this vehicle was put into rental. If the agreement is extended, this amount can go up significantly. Under no circumstances can the maximum legal limit of 30 days be exceeded.',
            'consent_text' => 'I agree to sign this rental agreement electronically. My electronic initials and signature count the same as signing on paper.',
        ];
    }

    /**
     * The active template. Installs the current default version the first time, and replaces an
     * older default version that was never approved (an approved template is never replaced here).
     */
    public static function ensureActive(): AgreementTemplate
    {
        $active = AgreementTemplate::active();
        if ($active !== null && ($active->approved_at !== null || version_compare($active->version, self::VERSION, '>='))) {
            return $active;
        }

        return DB::transaction(function () use ($active) {
            $active?->update(['is_active' => false]);

            return tap(AgreementTemplate::query()->firstOrCreate(
                ['version' => self::VERSION],
                ['title' => 'Rental agreement', 'body' => self::body(), 'is_active' => true],
            ), fn (AgreementTemplate $t) => $t->is_active || $t->update(['is_active' => true]));
        });
    }
}
