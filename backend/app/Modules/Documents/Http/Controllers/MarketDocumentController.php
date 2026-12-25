<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\MarketDocument;
use App\Modules\Documents\Models\MarketDocumentFile;
use App\Modules\Documents\Services\DocumentRenderer;
use App\Modules\Documents\Support\DocumentCatalog;
use App\Modules\Documents\Support\HtmlSanitizer;
use App\Modules\Markets\Models\Market;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Documents d'un marché : liste, aperçu, lettre modifiée pour ce marché, retour au modèle, fichier fourni à la place. */
class MarketDocumentController extends Controller
{
    public function __construct(private CurrentStructure $current, private DocumentRenderer $renderer) {}

    public function index(string $id): JsonResponse
    {
        $market = Market::with(['lots:id,market_id,name', 'deliveries:id,market_id,number,delivered_on'])->findOrFail($id);
        $saved = MarketDocument::where('market_id', $market->id)->get(['type', 'scope_id']);
        $own = MarketDocumentFile::where('market_id', $market->id)->get(['type', 'scope_id']);

        return response()->json([
            'documents' => collect(DocumentCatalog::DOCUMENTS)->map(fn ($d, $type) => [
                'type' => $type, 'title' => $d['title'], 'step' => $d['step'], 'kind' => $d['kind'], 'scope' => $d['scope'],
                'saved' => $saved->where('type', $type)->pluck('scope_id')->values(),
                'replaceable' => DocumentCatalog::replaceable($type),
                'own_file' => $own->where('type', $type)->pluck('scope_id')->values(),
            ])->values(),
            'lots' => $market->lots->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
            'staff' => StaffMember::where('active', true)->orderBy('id')->get(['id', 'full_name', 'position']),
            'technical_pieces' => $market->technical_pieces ?? [],
            'deliveries' => $market->deliveries->map(fn ($d) => ['id' => $d->id, 'number' => $d->number, 'delivered_on' => $d->delivered_on->toDateString()])->values(),
            'invoice_number' => $market->invoice_number,
            'proforma_number' => $market->proforma_number,
        ]);
    }

    public function show(Request $request, string $id, string $type): JsonResponse
    {
        $request->validate(['lot' => ['nullable', 'integer'], 'staff' => ['nullable', 'integer'], 'delivery' => ['nullable', 'integer'], 'date' => ['nullable', 'date']]);
        $market = Market::findOrFail($id);
        $doc = $this->renderer->render($market, $type, $request->integer('lot') ?: null, $request->integer('staff') ?: null, $request->query('date'), $request->integer('delivery') ?: null);
        $s = $this->current->get();
        $values = $this->renderer->values($market);

        return response()->json($doc + [
            'type' => $type,
            'market' => ['id' => $market->id, 'title' => $market->title],
            'templates' => DocumentCatalog::get($type)['kind'] === 'letter'
                ? DocumentTemplate::where('type', $type)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'procedure_type_id', 'is_default', 'body'])
                : [],
            'sign' => [
                'company' => $s->acronym ?: $s->name,
                'title' => $s->signatory_title ?: 'Le Directeur Général',
                'name' => $s->signatory_name,
                'place' => $values['ville'],
                'date' => $values['date'],
            ],
        ]);
    }

    /** Enregistre la lettre modifiée pour ce marché (lot ou employé). */
    public function update(Request $request, string $id, string $type): JsonResponse
    {
        $market = Market::findOrFail($id);
        abort_unless((DocumentCatalog::get($type)['kind'] ?? null) === 'letter', 404, 'Seules les lettres se modifient.');
        $data = $request->validate([
            'scope_id' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'max:200000'],
            'document_template_id' => ['nullable', Rule::exists('document_templates', 'id')->where('structure_id', $this->current->id())],
        ], [], ['body' => 'texte de la lettre']);

        MarketDocument::updateOrCreate(
            ['market_id' => $market->id, 'type' => $type, 'scope_id' => $data['scope_id'] ?? null],
            ['body' => HtmlSanitizer::clean($data['body']), 'document_template_id' => $data['document_template_id'] ?? null, 'updated_by' => Auth::id()],
        );

        return response()->json(['message' => 'Lettre enregistrée pour ce marché.']);
    }

    /** Utilise son propre fichier (Word, PDF, image) à la place du document généré. */
    public function attach(Request $request, string $id, string $type): JsonResponse
    {
        $market = Market::findOrFail($id);
        abort_unless(DocumentCatalog::replaceable($type), 404, 'Ce document ne peut pas être remplacé par un fichier.');
        $data = $request->validate([
            'scope_id' => ['nullable', 'integer'],
            'file_id' => ['required', Rule::exists('files', 'id')->where('structure_id', $this->current->id())],
        ], [], ['file_id' => 'fichier']);

        $previous = MarketDocumentFile::where('market_id', $market->id)->where('type', $type)->where('scope_id', $data['scope_id'] ?? null)->first();
        if ($previous && $previous->file_id !== (int) $data['file_id']) {
            $old = StoredFile::find($previous->file_id);
            $previous->delete();
            $old?->delete();
        }
        MarketDocumentFile::updateOrCreate(
            ['market_id' => $market->id, 'type' => $type, 'scope_id' => $data['scope_id'] ?? null],
            ['file_id' => $data['file_id'], 'updated_by' => Auth::id()],
        );

        return response()->json(['message' => 'Votre fichier sera utilisé pour ce document.']);
    }

    /** Revient au document généré : le fichier fourni est supprimé. */
    public function detach(Request $request, string $id, string $type): JsonResponse
    {
        $market = Market::findOrFail($id);
        $own = MarketDocumentFile::where('market_id', $market->id)->where('type', $type)
            ->where('scope_id', $request->integer('scope_id') ?: null)->first();
        if ($own) {
            $file = StoredFile::find($own->file_id);
            $own->delete();
            $file?->delete();
        }

        return response()->json(['message' => 'Le document généré est de nouveau utilisé.']);
    }

    /** Revient au modèle : la version modifiée pour ce marché est oubliée. */
    public function destroy(Request $request, string $id, string $type): JsonResponse
    {
        $market = Market::findOrFail($id);
        MarketDocument::where('market_id', $market->id)->where('type', $type)
            ->where('scope_id', $request->integer('scope_id') ?: null)->delete();

        return response()->json(['message' => 'Lettre remise au modèle.']);
    }
}
