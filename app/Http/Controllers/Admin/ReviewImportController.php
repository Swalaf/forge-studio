<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessReviewImport;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewImport;
use App\Models\ReviewImportRow;
use App\Services\Reviews\Import\FeedbackAssistant;
use App\Services\Reviews\Import\ImportPublisher;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviewImportController extends Controller
{
    public function index(): View
    {
        return view('admin.reviews.imports', $this->page() + [
            'imports' => ReviewImport::withCount(['rows', 'rows as waiting_count' => fn ($query) => $query->where('status', 'waiting'), 'rows as published_count' => fn ($query) => $query->where('status', 'published')])
                ->latest('id')->paginate(15),
            'products' => $this->products(),
            'hasAi' => FeedbackAssistant::isConfigured(),
            'hasYouTube' => filled(config('services.youtube.key')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $source = $request->validate(['source' => ['required', Rule::in(array_keys(ReviewImport::SOURCES))]])['source'];
        $data = $request->validate([
            'file' => match ($source) {
                'csv' => ['required', 'file', 'max:10240', 'extensions:csv,txt,xlsx'],
                'whatsapp' => ['required', 'file', 'max:20480', 'extensions:txt,zip'],
                default => ['prohibited'],
            },
            'product_id' => ['nullable', $this->productRule()],
            'own_names' => [Rule::requiredIf($source === 'whatsapp'), 'nullable', 'string', 'max:300'],
            'date_order' => ['nullable', Rule::in(['dmy', 'mdy'])],
            'link' => ['nullable', 'string', 'max:300'],
            'text' => [Rule::requiredIf($source === 'youtube' && ! $request->filled('link')), 'nullable', 'string', 'max:500000'],
            'review_text' => [Rule::requiredIf($source === 'manual'), 'nullable', 'string', 'max:3000'],
            'author' => ['nullable', 'string', 'max:120'],
            'contact' => ['nullable', 'string', 'max:200'],
            'country' => ['nullable', 'string', 'max:60'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'own_names.required' => 'Write your own name as it appears in the chat, so your messages are left out.',
            'text.required' => 'Paste the comments, or give a video link.',
        ]);

        $file = $request->file('file');
        // An Excel file is checked by its content too; the reader refuses anything it cannot parse.
        if ($file && $file->getClientOriginalExtension() === 'xlsx' && file_get_contents($file->getRealPath(), length: 2) !== 'PK') {
            return back()->withErrors(['file' => 'That is not a real Excel file. Save it again from Excel, or as CSV.']);
        }

        $import = ReviewImport::create([
            'admin_id' => $request->user()->id,
            'source' => $source,
            'label' => Str::limit($file?->getClientOriginalName() ?? ($data['link'] ?? null) ?: ReviewImport::SOURCES[$source].', '.now()->format('d M Y'), 150, ''),
            'file_path' => $file?->storeAs('review-imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), 'local'),
            'options' => array_filter([
                'product_id' => $data['product_id'] ?? null, 'own_names' => $data['own_names'] ?? null, 'date_order' => $data['date_order'] ?? null,
                'link' => $data['link'] ?? null, 'text' => $data['text'] ?? null, 'use_ai' => $request->boolean('use_ai'), 'keep_all' => $request->boolean('keep_all'),
                'entries' => $source === 'manual' ? [[
                    'text' => $data['review_text'], 'author' => $data['author'] ?? null, 'contact' => $data['contact'] ?? null, 'country' => $data['country'] ?? null,
                    'rating' => $data['rating'] ?? null, 'date' => $data['date'] ?? null, 'product_id' => $data['product_id'] ?? null,
                ]] : null,
            ]),
        ]);
        AuditLog::record('review_import.created', $import, ['source' => $source, 'ai' => $request->boolean('use_ai')]);

        // One typed-in review needs no waiting.
        $source === 'manual' ? ProcessReviewImport::dispatchSync($import) : ProcessReviewImport::dispatch($import);

        return redirect()->route('admin.review-imports.show', $import);
    }

    public function show(Request $request, ReviewImport $import): View
    {
        $status = in_array($request->query('status'), ['waiting', 'skipped', 'published'], true) ? $request->query('status') : 'waiting';

        return view('admin.reviews.import-show', $this->page() + [
            'import' => $import->load('admin'),
            'rows' => $import->rows()->where('status', $status)->with('product')->orderBy('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'counts' => $import->rows()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'ready' => $import->rows()->where('status', 'waiting')->whereNotNull('product_id')->count(),
            'unchecked' => $import->option('use_ai') ? $import->rows()->where('status', 'waiting')->where('ai_checked', false)->count() : 0,
            'products' => $this->products(),
        ]);
    }

    public function updateRow(Request $request, ReviewImport $import, ReviewImportRow $row): RedirectResponse
    {
        abort_unless($row->review_import_id === $import->id && $row->status !== 'published', 404);
        $data = $request->validate([
            'product_id' => ['nullable', $this->productRule()],
            'body' => ['required', 'string', 'max:3000'],
            'title' => ['nullable', 'string', 'max:120'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'country' => ['nullable', 'string', 'max:60'],
            'status' => ['required', Rule::in(['waiting', 'skipped'])],
        ]);
        if (($data['rating'] ?? null) !== null && (int) $data['rating'] !== $row->rating) {
            $request->validate(['rating_confirmed' => ['accepted']], ['rating_confirmed.accepted' => 'Confirm that the customer gave this rating. Without one, leave it empty and it is shown as a testimonial.']);
        }

        $before = $row->only('rating', 'product_id', 'status');
        $row->update($data + ['title' => null, 'rating' => null, 'country' => null, 'product_id' => null, 'fingerprint' => Review::fingerprintOf($data['body'])]);
        AuditLog::record('review_import.row_edited', $import, ['row' => $row->id, 'before' => $before, 'after' => $row->only('rating', 'product_id', 'status')]);

        return back()->with('status', 'Row saved.');
    }

    /** Assign a script, skip, bring back or publish many rows at once. */
    public function bulk(Request $request, ReviewImport $import, ImportPublisher $publisher): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'skip', 'restore', 'publish', 'publish_all'])],
            'rows' => ['required_unless:action,publish_all', 'array', 'max:500'],
            'rows.*' => ['integer'],
            'product_id' => ['nullable', 'required_if:action,assign', $this->productRule()],
            'names' => ['nullable', Rule::in(array_keys(ImportPublisher::NAMES))],
        ], ['rows.required_unless' => 'Tick at least one row.', 'product_id.required_if' => 'Choose a script.']);

        $rows = $import->rows()->when($data['action'] !== 'publish_all', fn ($query) => $query->whereKey($data['rows'] ?? []));

        if (in_array($data['action'], ['publish', 'publish_all'], true)) {
            $request->validate(['permission' => ['accepted']], ['permission.accepted' => 'Confirm that these are real messages and that you may publish them.']);
            $published = $publisher->publish($import, $rows->where('status', 'waiting')->whereNotNull('product_id')->get(), $data['names'] ?? 'short');

            return back()->with('status', $published.' published.'.($published ? '' : ' Rows need a script first.'));
        }

        $changed = match ($data['action']) {
            'assign' => $rows->where('status', '!=', 'published')->update(['product_id' => $data['product_id']]),
            'skip' => $rows->where('status', 'waiting')->update(['status' => 'skipped']),
            'restore' => $rows->where('status', 'skipped')->update(['status' => 'waiting']),
        };
        AuditLog::record('review_import.rows_'.$data['action'], $import, ['rows' => $changed]);

        return back()->with('status', $changed.' '.str('row')->plural($changed).' changed.');
    }

    /** Deletes the private copies. Reviews that were already published stay. */
    public function destroy(ReviewImport $import): RedirectResponse
    {
        $published = $import->rows()->where('status', 'published')->count();
        if ($published) {
            return back()->withErrors(['import' => 'This import has '.$published.' published '.str('review')->plural($published).', so its originals are kept as proof.']);
        }
        AuditLog::record('review_import.deleted', $import, ['label' => $import->label]);
        if ($import->file_path) {
            Storage::disk('local')->delete($import->file_path);
        }
        $import->delete();

        return redirect()->route('admin.review-imports.index')->with('status', 'Import deleted.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Review', 'Name', 'Contact', 'Country', 'Product', 'Rating', 'Date', 'Title'], escape: '');
            fclose($out);
        }, 'review-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    private function productRule(): mixed
    {
        return Rule::exists('products', 'id')->where('listing_type', 'software');
    }

    private function products(): mixed
    {
        return Product::software()->whereIn('status', ['live', 'hidden'])->orderBy('title')->pluck('title', 'id');
    }

    /** @return array<string, mixed> */
    private function page(): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('review-imports')];
    }
}
