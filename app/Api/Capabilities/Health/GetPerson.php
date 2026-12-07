<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Pagination;
use App\Medical\Queries\ArchiveQuery;
use App\Models\User;

/**
 * One person with the records grouped as the web person page shows them. Without `section` each group is cut to `limit`
 * (default 25) and has_more says which are longer; with `section` that one group is paged with `cursor` (P-05).
 */
class GetPerson implements CapabilityHandler
{
    private const SECTIONS = ['visits' => 'visit', 'allergies' => 'allergy', 'medications' => 'medication', 'vaccinations' => 'vaccination'];

    public function __construct(private readonly HealthView $view, private readonly ArchiveQuery $archive) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person']);
        $person = $this->view->person($viewer, $subject);
        $section = $input['section'] ?? null;

        if ($section !== null) {
            $page = Pagination::slice($this->view->records($viewer, $subject, self::SECTIONS[$section]), $input['cursor'] ?? null, $input['limit'] ?? null);

            return ['person' => $person, 'section' => $section, 'data' => $page['data'], 'next_cursor' => $page['next_cursor']];
        }

        $limit = (int) ($input['limit'] ?? Pagination::DEFAULT_LIMIT);
        $out = ['person' => $person];
        $more = [];
        foreach (self::SECTIONS as $name => $kind) {
            $all = $this->view->records($viewer, $subject, $kind);
            $out[$name] = array_slice($all, 0, $limit);
            $more[$name] = count($all) > $limit;
        }
        $out['has_more'] = $more;
        $out['archive'] = array_map(fn (array $a) => ['type' => $a['type'], 'id' => $a['id'], 'label' => $a['label'], 'date' => $a['date'], 'archived_on' => $a['archivedOn']], $this->archive->forSubject($viewer, $subject));

        return $out;
    }
}
