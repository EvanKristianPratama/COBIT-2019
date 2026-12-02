<?php

namespace App\Services\CobitRole;

use App\Models\MstEvidenceRef;
use App\Models\MstPractice;
use App\Services\Assessment\Evidence\EvidenceReferenceCatalog;
use App\Services\Assessment\Evidence\ReferenceInfoflowMapping;
use Illuminate\Support\Collection;

/**
 * Information flows (input → output) per practice, each with the translated document references
 * (master evidence, mst_evidence_ref) mapped to that input/output via trs_evidence_ref_infoflow.
 */
class PracticeInfoflowService
{
    public const EAGER_LOADS = ['infoflowinput.connectedoutputs', 'infoflowoutput'];

    public function __construct(
        private readonly EvidenceReferenceCatalog $catalog,
        private readonly ReferenceInfoflowMapping $flowMapping
    ) {
    }

    /**
     * @param  Collection<int, MstPractice>  $practices  loaded with self::EAGER_LOADS
     * @param  list<string>  $objectiveIds
     * @return array{flows: array<string, list<array<string, mixed>>>, unmapped_refs: array<string, list<array<string, string>>>}
     */
    public function build(Collection $practices, array $objectiveIds, int $focusAreaId): array
    {
        $references = $this->references($objectiveIds, $focusAreaId);
        $refsByInput = [];
        $refsByOutput = [];
        $mappedRefIds = [];

        foreach ($references as $reference) {
            foreach ($reference->relationLoaded('infoflowMappings') ? $reference->infoflowMappings : [] as $mapping) {
                if ($mapping->input_id) {
                    $refsByInput[(int) $mapping->input_id][$reference->id] = $reference;
                }
                if ($mapping->output_id) {
                    $refsByOutput[(int) $mapping->output_id][$reference->id] = $reference;
                }
                $mappedRefIds[$reference->id] = true;
            }
        }

        $flows = [];
        foreach ($practices as $practice) {
            $flows[(string) $practice->practice_id] = collect($this->pairs($practice))
                ->map(fn (array $pair): array => [
                    'from' => $this->text($pair['input']?->from),
                    'input' => $this->text($pair['input']?->description),
                    'output' => $this->text($pair['output']?->description),
                    'to' => $this->text($pair['output']?->to),
                    'refs' => $this->present(array_values(
                        ($refsByInput[(int) $pair['input']?->input_id] ?? []) + ($refsByOutput[(int) $pair['output']?->output_id] ?? [])
                    )),
                ])
                ->filter(fn (array $flow): bool => $flow['input'] !== '' || $flow['output'] !== '')
                ->values()
                ->all();
        }

        $unmapped = $references
            ->reject(fn (MstEvidenceRef $reference): bool => isset($mappedRefIds[$reference->id]))
            ->groupBy('objective_id')
            ->map(fn (Collection $refs): array => $this->present($refs->all()))
            ->all();

        return ['flows' => $flows, 'unmapped_refs' => $unmapped];
    }

    /**
     * Same pairing as the Information Flows tab: each input with its connected outputs,
     * plus outputs of the practice that no input points to.
     *
     * @return list<array{input: mixed, output: mixed}>
     */
    private function pairs(MstPractice $practice): array
    {
        $pairs = [];
        $connectedOutputIds = [];

        foreach ($practice->infoflowinput ?? [] as $input) {
            $outputs = $input->connectedoutputs ?? collect();
            foreach ($outputs as $output) {
                $pairs[] = ['input' => $input, 'output' => $output];
                $connectedOutputIds[(int) $output->output_id] = true;
            }
            if ($outputs->isEmpty()) {
                $pairs[] = ['input' => $input, 'output' => null];
            }
        }

        foreach ($practice->infoflowoutput ?? [] as $output) {
            if (! isset($connectedOutputIds[(int) $output->output_id])) {
                $pairs[] = ['input' => null, 'output' => $output];
            }
        }

        return $pairs;
    }

    /**
     * @param  list<string>  $objectiveIds
     * @return Collection<int, MstEvidenceRef>
     */
    private function references(array $objectiveIds, int $focusAreaId): Collection
    {
        if ($objectiveIds === [] || ! $this->catalog->available()) {
            return collect();
        }

        $references = MstEvidenceRef::query()
            ->where('focus_area_id', $focusAreaId)
            ->whereIn('objective_id', $objectiveIds)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($this->flowMapping->available()) {
            $references->load('infoflowMappings');
        }

        return $references;
    }

    /**
     * @param  list<MstEvidenceRef>  $references
     * @return list<array{code: string, name: string, note: string}>
     */
    private function present(array $references): array
    {
        return array_map(fn (MstEvidenceRef $reference): array => [
            'code' => 'REF-'.str_pad((string) $reference->id, 4, '0', STR_PAD_LEFT),
            'name' => (string) $reference->nama_dokumen,
            'note' => (string) $reference->keterangan,
        ], $references);
    }

    private function text(?string $value): string
    {
        return $this->flowMapping->displayText($value);
    }
}
