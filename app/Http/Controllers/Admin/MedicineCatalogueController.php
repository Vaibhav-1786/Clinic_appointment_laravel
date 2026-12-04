<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\MedicineRequest;
use App\Models\Medicine;
use App\Models\PrescriptionItem;
use App\Services\Clinical\MedicineCatalogueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MedicineCatalogueController extends Controller
{
    public function __construct(private readonly MedicineCatalogueService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', Medicine::class);
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : 'all';
        $form = in_array($request->query('form'), MedicineCatalogueService::FORMS, true) ? $request->query('form') : null;

        $list = Medicine::query()
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)->orWhere('category', 'like', $like));
            })
            ->when($status !== 'all', fn ($w) => $w->where('is_active', $status === 'active'))
            ->when($form, fn ($w) => $w->where('dosage_form', $form))
            ->orderBy('name')->orderBy('strength')->paginate(25)->withQueryString();

        return view('admin.medicines.index', ['medicines' => $list, 'q' => $q, 'status' => $status, 'form' => $form, 'forms' => MedicineCatalogueService::FORMS]);
    }

    public function create(): View
    {
        $this->authorize('manage', Medicine::class);

        return view('admin.medicines.form', ['medicine' => new Medicine(['is_active' => true]), 'forms' => MedicineCatalogueService::FORMS]);
    }

    public function store(MedicineRequest $request): RedirectResponse
    {
        $this->authorize('manage', Medicine::class);
        $m = $this->service->create($request->user(), $request->validated());

        return redirect()->route('admin.medicines.show', $m)->with('status', 'Medicine added to the catalogue.');
    }

    public function show(Medicine $medicine): View
    {
        $this->authorize('manage', Medicine::class);

        return view('admin.medicines.show', ['medicine' => $medicine, 'usedCount' => PrescriptionItem::query()->where('medicine_id', $medicine->id)->count()]);
    }

    public function edit(Medicine $medicine): View
    {
        $this->authorize('manage', Medicine::class);

        return view('admin.medicines.form', ['medicine' => $medicine, 'forms' => MedicineCatalogueService::FORMS]);
    }

    public function update(MedicineRequest $request, Medicine $medicine): RedirectResponse
    {
        $this->authorize('manage', Medicine::class);
        $this->service->update($medicine, $request->user(), $request->validated());

        return redirect()->route('admin.medicines.show', $medicine)->with('status', 'Catalogue entry updated. Existing prescriptions were not changed.');
    }

    public function deactivate(Request $request, Medicine $medicine): RedirectResponse
    {
        $this->authorize('manage', Medicine::class);
        $this->service->deactivate($medicine, $request->user());

        return back()->with('status', 'Medicine deactivated. It can no longer be newly prescribed; existing prescriptions are unchanged.');
    }

    public function reactivate(Request $request, Medicine $medicine): RedirectResponse
    {
        $this->authorize('manage', Medicine::class);
        $this->service->reactivate($medicine, $request->user());

        return back()->with('status', 'Medicine reactivated.');
    }
}
