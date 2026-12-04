<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Company;
use App\Models\Supplier;
use App\Models\ToolTransaction;
use App\Models\ToolTransactionItem;
use App\Models\StatusLabel;
use App\Models\User;
use App\Models\EventChecklist;
use App\Models\EventChecklistSubmission;
use App\Services\EventChecklistService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Http\Request;
use \Illuminate\Contracts\View\View;
use \Illuminate\Http\RedirectResponse;

/**
 * This controller handles all actions related to Asset Maintenance for
 * the Snipe-IT Asset Management application.
 *
 * @version    v2.0
 */
class AssetMaintenancesController extends Controller
{
    /**
    * Checks for permissions for this action.
    *
    * @todo This should be replaced with middleware and/or policies
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @version v1.0
    * @since [v1.8]
    */
    private static function getInsufficientPermissionsRedirect(): RedirectResponse
    {
        return redirect()->route('maintenances.index')
          ->with('error', trans('general.insufficient_permissions'));
    }

    /**
    *  Returns a view that invokes the ajax tables which actually contains
    * the content for the asset maintenances listing, which is generated in getDatatable.
    *
    * @todo This should be replaced with middleware and/or policies
    * @see AssetMaintenancesController::getDatatable() method that generates the JSON response
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @version v1.0
    * @since [v1.8]
    */
    public function index() : View
    {
        $this->authorize('view', Asset::class);
        return view('asset_maintenances/index');
    }

    /**
     *  Returns a form view to create a new asset maintenance.
     *
     * @see AssetMaintenancesController::postCreate() method that stores the data
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     * @version v1.0
     * @since [v1.8]
     * @return mixed
     */
    public function create() : View
    {
        $this->authorize('update', Asset::class);
        $asset = null;

        if ($asset = Asset::find(request('asset_id'))) {
            // We have to set this so that the correct property is set in the select2 ajax dropdown
            $asset->asset_id = $asset->id;
        }

        // Prepare Asset Maintenance Type List
        $assetMaintenanceType = [
                                    '' => 'Select an asset maintenance type',
                                ] + AssetMaintenance::getImprovementOptions();
        $assetMaintenanceTypes = $this->visibleMaintenanceStatusLabels();
        // Mark the selected asset, if it came in

        return view('asset_maintenances/edit')
                   ->with('asset', $asset)
                   ->with('suppliers', Supplier::orderBy('name')->get(['id', 'name']))
                   ->with('assetMaintenanceType', $assetMaintenanceType)
                   ->with('assetMaintenanceTypes', $assetMaintenanceTypes)
                   ->with('eventChecklists', EventChecklist::with('template')->whereIn(
                       'to_status_id',
                       $assetMaintenanceTypes->pluck('id')
                   )->whereNull('category_id')->get())
                   ->with('item', new AssetMaintenance);
    }

    /**
    *  Validates and stores the new asset maintenance
    *
    * @see AssetMaintenancesController::getCreate() method for the form
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @version v1.0
    * @since [v1.8]
    */
    public function store(Request $request) : RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $asset_ids = (array) $request->input('asset_id');
        $request->validate([
            'asset_id' => ['required'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'asset_maintenance_type' => ['required', 'string'],
        ]);

        $maintenanceStatus = $this->maintenanceStatus($request->input('asset_maintenance_type'));
        if (!$maintenanceStatus) {
            return redirect()->back()->withInput()->with('error', 'The selected maintenance status is not configured.');
        }

        $checklistService = app(EventChecklistService::class);
        $checklistsByAsset = [];
        foreach ($asset_ids as $assetId) {
            $assetForChecklist = Asset::find($assetId);
            if (!$assetForChecklist) {
                return redirect()->back()->withInput()->with('error', 'A selected asset could not be found.');
            }
            $checklist = $checklistService->forStatus($assetForChecklist, $maintenanceStatus->id);
            $checklistsByAsset[$assetId] = $checklist;

            if ($checklist && $checklistService->hasResponses(
                $checklist,
                $request->input('event_checklist_rows'),
                $request->file('event_checklist_files')
            )) {
                $checklistErrors = $checklistService->validate(
                    $checklist,
                    $request->input('event_checklist_rows'),
                    $request->file('event_checklist_files'),
                    false
                );
                if ($checklistErrors->isNotEmpty()) {
                    return redirect()->back()->withInput()->withErrors($checklistErrors);
                }
            }
        }

        $created = 0;
        $failed = [];
        $errorDetails = [];

        // Generate one document number for all assets with same vendor
        $documentNumber = AssetMaintenance::generateDocumentNumber();

        foreach ($asset_ids as $asset_id) {
            $asset = Asset::find($asset_id);
            if ((! Company::isCurrentUserHasAccess($asset)) && ($asset != null)) {
                $failed[] = $asset_id;
                $errorDetails[] = 'Tidak punya akses ke asset ID: '.$asset_id;
                continue;
            }

            $assetMaintenance = new AssetMaintenance();
            $assetMaintenance->document_number = $documentNumber; // Use generated document number
            $assetMaintenance->asset_id = $asset_id;
            $assetMaintenance->supplier_id = $request->input('supplier_id');
            $assetMaintenance->is_warranty = $request->input('is_warranty');
            $assetMaintenance->cost = $request->input('cost');
            $assetMaintenance->notes = $request->input('notes');
            $assetMaintenance->asset_maintenance_type = $request->input('asset_maintenance_type');
            $assetMaintenance->title = $request->input('title');
            $assetMaintenance->start_date = $request->input('start_date');
            $assetMaintenance->completion_date = $request->input('completion_date');
            $assetMaintenance->created_by = Auth::id();
            $oldStatusId = (int) $asset->status_id;
            $checklist = $checklistsByAsset[$asset_id] ?? null;

            // Update asset status based on maintenance type
            if ($asset && $request->input('asset_maintenance_type')) {
                $maintenanceType = $request->input('asset_maintenance_type');
                $statusLabel = $this->maintenanceStatus($maintenanceType);
                
                if ($statusLabel) {
                    $asset->status_id = $statusLabel->id;
                    $asset->save();
                }
            }

            if (($assetMaintenance->completion_date !== null)
                && ($assetMaintenance->start_date !== '')
                && ($assetMaintenance->start_date !== '0000-00-00')
            ) {
                $startDate = Carbon::parse($assetMaintenance->start_date);
                $completionDate = Carbon::parse($assetMaintenance->completion_date);
                $assetMaintenance->asset_maintenance_time = (int) $completionDate->diffInDays($startDate, true);
            }

            if ($assetMaintenance->save()) {
                
                // If maintenance is marked as completed (using is_warranty as completed flag), update asset status to in-checking
                if ($assetMaintenance->is_warranty && $asset) {
                    $inCheckingStatus = $this->inCheckingStatus();
                    
                    if ($inCheckingStatus) {
                        $asset->status_id = $inCheckingStatus->id;
                        $asset->save();
                    }
                }

                if ($checklist && $checklistService->hasResponses(
                    $checklist,
                    $request->input('event_checklist_rows'),
                    $request->file('event_checklist_files')
                )) {
                    $checklistService->record(
                        $checklist,
                        $asset,
                        $oldStatusId,
                        (int) $maintenanceStatus->id,
                        $request->input('event_checklist_rows'),
                        Auth::id(),
                        $request->file('event_checklist_files'),
                        (int) $assetMaintenance->id
                    );
                }
                
                $created++;
            } else {
                $failed[] = $asset_id;
                $errorDetails[] = 'Gagal menyimpan maintenance untuk asset ID: '.$asset_id.' ('.($asset ? $asset->asset_tag : '-') .')';
            }
        }

        if ($created > 0 && count($failed) > 0) {
            $failedAssets = Asset::whereIn('id', $failed)->pluck('asset_tag', 'id')->toArray();
            $failedList = collect($failedAssets)->map(function($tag, $id) {
                return $tag ? $tag.' (ID:'.$id.')' : 'ID:'.$id;
            })->implode(', ');
            
            $successMessage = 'Beberapa maintenance berhasil dibuat dengan nomor dokumen: <b>' . $documentNumber . '</b>, namun gagal untuk asset berikut: <b>'.$failedList.'</b>';
            
            return redirect()->route('maintenances.index')
                ->with('partial_success', $successMessage)
                ->with('partial_error_detail', $errorDetails ?? []);
        }

        if ($created > 0) {
            $successMessage = trans('admin/asset_maintenances/message.create.success') . ' Nomor dokumen: <b>' . $documentNumber . '</b>';
            return redirect()->route('maintenances.index')
                ->with('success', $successMessage);
        }

        return redirect()->back()->withInput()->withErrors(['asset_id' => 'No valid asset selected or failed to save.']);
    }

    /**
    *  Returns a form view to edit a selected asset maintenance.
    *
    * @see AssetMaintenancesController::postEdit() method that stores the data
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @param int $assetMaintenanceId
    * @version v1.0
    * @since [v1.8]
    */
    public function edit(AssetMaintenance $maintenance) : View | RedirectResponse
    {
        $this->authorize('update', Asset::class);
        if ((!$maintenance->asset) || ($maintenance->asset->deleted_at!='')) {
            return redirect()->route('maintenances.index')->with('error', 'asset does not exist');
        } elseif (! Company::isCurrentUserHasAccess($maintenance->asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        // Prepare Improvement Type List
        $assetMaintenanceType = ['' => 'Select an improvement type'] + AssetMaintenance::getImprovementOptions();
        $maintenanceStatusId = optional($this->maintenanceStatus($maintenance->asset_maintenance_type))->id;
        $checklistSubmission = $this->checklistSubmissionForMaintenance($maintenance, $maintenanceStatusId);
        $eventChecklists = EventChecklist::with('template')
            ->where('to_status_id', $maintenanceStatusId)
            ->whereNull('category_id')
            ->get();

        if ($checklistSubmission?->checklist
            && ! $eventChecklists->contains('id', $checklistSubmission->checklist->id)
        ) {
            $eventChecklists->push($checklistSubmission->checklist);
        }

        $eventChecklistValues = $checklistSubmission?->checklist
            ? [$checklistSubmission->event_checklist_id => ($checklistSubmission->rows ?? [])]
            : [];

        return view('asset_maintenances/edit')
                   ->with('selectedAsset', null)
                   ->with('suppliers', Supplier::orderBy('name')->get(['id', 'name']))
                   ->with('assetMaintenanceType', $assetMaintenanceType)
                   ->with('assetMaintenanceTypes', $this->visibleMaintenanceStatusLabels())
                   ->with('eventChecklists', $eventChecklists)
                   ->with('eventChecklistSubmission', $checklistSubmission)
                   ->with('eventChecklistValues', $eventChecklistValues)
                   ->with('item', $maintenance);
    }

    /**
     *  Validates and stores an update to an asset maintenance
     *
     * @see AssetMaintenancesController::postEdit() method that stores the data
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     * @param Request $request
     * @param int $assetMaintenanceId
     * @version v1.0
     * @since [v1.8]
     */
    public function update(Request $request, AssetMaintenance $maintenance) : View | RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'asset_maintenance_type' => ['required', 'string'],
        ]);

       if ((!$maintenance->asset) || ($maintenance->asset->deleted_at!='')) {
                return redirect()->route('maintenances.index')->with('error', 'asset does not exist');
        } elseif (! Company::isCurrentUserHasAccess($maintenance->asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        $asset = Asset::find($request->input('asset_id'));

        if (!$asset) {
            return redirect()->back()->withInput()->with('error', 'The selected asset could not be found.');
        }

        $maintenanceStatus = $this->maintenanceStatus($request->input('asset_maintenance_type'));
        if (!$maintenanceStatus) {
            return redirect()->back()->withInput()->with('error', 'The selected maintenance status is not configured.');
        }

        $checklistService = app(EventChecklistService::class);
        $oldStatusId = (int) $asset->status_id;
        $checklistSubmission = $this->checklistSubmissionForMaintenance($maintenance, (int) $maintenanceStatus->id);
        $checklist = $checklistSubmission?->checklist
            ?? $checklistService->forStatus($asset, (int) $maintenanceStatus->id);

        if ($checklist && $checklistService->hasResponses(
            $checklist,
            $request->input('event_checklist_rows'),
            $request->file('event_checklist_files')
        )) {
            $checklistErrors = $checklistService->validate(
                $checklist,
                $request->input('event_checklist_rows'),
                $request->file('event_checklist_files'),
                false
            );
            if ($checklistErrors->isNotEmpty()) {
                return redirect()->back()->withInput()->withErrors($checklistErrors);
            }
        }
        
        // Don't update document_number - it's auto-generated and should not be changed
        $maintenance->supplier_id = $request->input('supplier_id');
        $maintenance->is_warranty = $request->input('is_warranty'); // This now represents "completed" status
        $maintenance->cost =  $request->input('cost');
        $maintenance->notes = $request->input('notes');

        if (! Company::isCurrentUserHasAccess($asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        // Save the asset maintenance data
        $maintenance->asset_id = $request->input('asset_id');
        $maintenance->asset_maintenance_type = $request->input('asset_maintenance_type');
        $maintenance->title = $request->input('title');
        $maintenance->start_date = $request->input('start_date');
        $maintenance->completion_date = $request->input('completion_date');

        // Update asset status based on maintenance type
        if ($asset && $request->input('asset_maintenance_type')) {
            $maintenanceType = $request->input('asset_maintenance_type');
            $statusLabel = $this->maintenanceStatus($maintenanceType);
            
            if ($statusLabel) {
                $asset->status_id = $statusLabel->id;
                $asset->save();
            }
        }

        if (($maintenance->completion_date == null)
        ) {
            if (($maintenance->asset_maintenance_time !== 0)
              || (! is_null($maintenance->asset_maintenance_time))
            ) {
                $maintenance->asset_maintenance_time = null;
            }
        }

        if (($maintenance->completion_date !== null)
          && ($maintenance->start_date !== '')
          && ($maintenance->start_date !== '0000-00-00')
        ) {
            $startDate = Carbon::parse($maintenance->start_date);
            $completionDate = Carbon::parse($maintenance->completion_date);
            $maintenance->asset_maintenance_time = (int) $completionDate->diffInDays($startDate, true);
        }

        // Was the asset maintenance created?
        if ($maintenance->save()) {

            // If maintenance is marked as completed (using is_warranty as completed flag), update asset status to in-checking
            if ($maintenance->is_warranty && $asset) {
                $inCheckingStatus = $this->inCheckingStatus();
                
                if ($inCheckingStatus) {
                    $asset->status_id = $inCheckingStatus->id;
                    $asset->save();
                }

            }

            if ($checklist && $checklistSubmission
                && ($request->has('event_checklist_submission_id')
                    || $request->has('event_checklist_rows')
                    || $request->hasFile('event_checklist_files'))
            ) {
                $checklistService->updateSubmission(
                    $checklistSubmission,
                    $request->input('event_checklist_rows'),
                    $request->file('event_checklist_files')
                );
            } elseif ($checklist && $checklistService->hasResponses(
                $checklist,
                $request->input('event_checklist_rows'),
                $request->file('event_checklist_files')
            )) {
                $checklistService->record(
                    $checklist,
                    $asset,
                    $oldStatusId,
                    (int) $maintenanceStatus->id,
                    $request->input('event_checklist_rows'),
                    Auth::id(),
                    $request->file('event_checklist_files'),
                    (int) $maintenance->id
                );
            }

            // Redirect to the new asset maintenance page
            return redirect()->route('maintenances.index')
                            ->with('success', trans('admin/asset_maintenances/message.edit.success'));
        }

        return redirect()->back()->withInput()->withErrors($maintenance->getErrors());
    }

    private function inCheckingStatus(): ?StatusLabel
    {
        return StatusLabel::query()
            ->where(function ($query) {
                $query->whereRaw('LOWER(name) = ?', ['in checking'])
                    ->orWhereRaw('LOWER(name) = ?', ['in-checking'])
                    ->orWhereRaw('LOWER(name) = ?', ['in_checking']);
            })
            ->first();
    }

    private function maintenanceStatusLabels()
    {
        return StatusLabel::query()
            ->where(function ($query) {
                $query->where('name', 'like', '%Repair%IT%')
                    ->orWhere('name', 'like', '%Repair%Vendor%');
            })
            ->get()
            ->sortBy(fn (StatusLabel $status) => $status->name)
            ->values();
    }

    private function visibleMaintenanceStatusLabels()
    {
        $statusLabels = $this->maintenanceStatusLabels();
        $user = Auth::user();

        if (! ($user instanceof User) || ! $user->isNtmClerk()) {
            return $statusLabels;
        }

        $vendorRepairStatus = $this->maintenanceStatus('IN Repair – Vendor');

        return $vendorRepairStatus
            ? $statusLabels->where('id', $vendorRepairStatus->id)->values()
            : collect();
    }

    private function checklistSubmissionForMaintenance(
        AssetMaintenance $maintenance,
        ?int $toStatusId
    ): ?EventChecklistSubmission {
        $with = ['checklist.fromStatus', 'checklist.toStatus', 'checklist.template'];
        $submission = EventChecklistSubmission::with($with)
            ->where('asset_maintenance_id', $maintenance->id)
            ->latest('id')
            ->first();

        if ($submission || ! $toStatusId) {
            return $submission;
        }

        return EventChecklistSubmission::with($with)
            ->whereNull('asset_maintenance_id')
            ->where('asset_id', $maintenance->asset_id)
            ->where('to_status_id', $toStatusId)
            ->where('created_at', '>=', $maintenance->created_at)
            ->latest('id')
            ->first();
    }

    private function maintenanceStatus(?string $name): ?StatusLabel
    {
        if (! $name) {
            return null;
        }

        $normalize = fn (string $value): string => preg_replace('/[\-\x{2013}\x{2014}]/u', '-', strtolower(trim($value)));

        return $this->maintenanceStatusLabels()->first(
            fn (StatusLabel $status) => $normalize($status->name) === $normalize($name)
        );
    }

    /**
    *  Delete an asset maintenance
    *
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @param int $assetMaintenanceId
    * @version v1.0
    * @since [v1.8]
    */
    public function destroy($assetMaintenanceId) : RedirectResponse
    {
        $this->authorize('update', Asset::class);
        // Check if the asset maintenance exists
        if (is_null($assetMaintenance = AssetMaintenance::find($assetMaintenanceId))) {
            // Redirect to the asset maintenance management page
            return redirect()->route('maintenances.index')
                           ->with('error', trans('admin/asset_maintenances/message.not_found'));
        } elseif (! Company::isCurrentUserHasAccess($assetMaintenance->asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        // Delete the asset maintenance
        $assetMaintenance->delete();

        // Redirect to the asset_maintenance management page
        return redirect()->route('maintenances.index')
                       ->with('success', trans('admin/asset_maintenances/message.delete.success'));
    }

    /**
    *  View an asset maintenance
    *
    * @author  Vincent Sposato <vincent.sposato@gmail.com>
    * @param int $assetMaintenanceId
    * @version v1.0
    * @since [v1.8]
    */
    public function show(AssetMaintenance $maintenance) : View | RedirectResponse
    {
        $this->authorize('view', Asset::class);
        if (! Company::isCurrentUserHasAccess($maintenance->asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        $checklistStatusId = optional($this->maintenanceStatus($maintenance->asset_maintenance_type))->id;
        $checklistSubmissions = EventChecklistSubmission::with(['checklist', 'submitter', 'fromStatus', 'toStatus'])
            ->where(function ($query) use ($maintenance, $checklistStatusId) {
                $query->where('asset_maintenance_id', $maintenance->id)
                    ->orWhere(function ($legacyQuery) use ($maintenance, $checklistStatusId) {
                        $legacyQuery->where('asset_id', $maintenance->asset_id)
                            ->where('to_status_id', $checklistStatusId)
                            ->where('created_at', '>=', $maintenance->created_at);
                    });
            })
            ->latest()
            ->get();

        return view('asset_maintenances/view')
            ->with('assetMaintenance', $maintenance)
            ->with('checklistSubmissions', $checklistSubmissions);
    }

    /**
    * Print asset maintenance details by asset ID.
    *
    * @param int $assetId
    * @return \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
    */
    public function print($assetMaintenanceId)
    {
        $this->authorize('view', Asset::class);

        $maintenance = \App\Models\AssetMaintenance::with(['asset', 'supplier'])->find($assetMaintenanceId);

        if (!$maintenance) {
            return redirect()->route('maintenances.index')->with('error', 'Asset Maintenance not found');
        }

        if (!Company::isCurrentUserHasAccess($maintenance->asset)) {
            return static::getInsufficientPermissionsRedirect();
        }

        // Get all maintenances with the same document number
        $allMaintenances = \App\Models\AssetMaintenance::with(['asset.model.category', 'asset.model.manufacturer', 'supplier'])
            ->where('document_number', $maintenance->document_number)
            ->get();

        return view('asset_maintenances.print')
            ->with('assetMaintenance', $maintenance)
            ->with('allMaintenances', $allMaintenances)
            ->with('snipeSettings', \App\Models\Setting::getSettings());
    }
}
