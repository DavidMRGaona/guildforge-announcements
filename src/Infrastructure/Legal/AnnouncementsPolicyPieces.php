<?php

declare(strict_types=1);

namespace Modules\Announcements\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about the announcements (announcements#98). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * Only the windows an account saw are kept: the counters of each window say how many times, never who. Whoever
 * changes that, or when it goes, goes over these texts too.
 */
final class AnnouncementsPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'announcements.popups',
                title: 'Ventanas emergentes',
                data: 'Qué ventanas emergentes ha visto o cerrado con la sesión iniciada, y cuándo, para no mostrárselas más veces de las previstas en ninguno de sus dispositivos. Sin la sesión iniciada, eso solo se guarda en su navegador.',
                legalBasis: 'Interés legítimo en no molestarle con lo ya visto (art. 6.1.f RGPD).',
                legalBases: [PersonalDataLegalBasis::LegitimateInterests],
                mandatory: 'No.',
                retention: 'Mientras existan la cuenta y la ventana. Al anonimizar la cuenta se borra.',
            ),
        ];
    }

    public function retention(): array
    {
        return [
            new PolicyLineDTO('<strong>Registro de ventanas emergentes vistas:</strong> Mientras existan la cuenta y la ventana.'),
        ];
    }
}
