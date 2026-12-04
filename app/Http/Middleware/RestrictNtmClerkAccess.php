<?php

namespace App\Http\Middleware;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Statuslabel;
use Closure;
use Illuminate\Http\Request;

class RestrictNtmClerkAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !$user->isNtmClerk()) {
            return $next($request);
        }

        $routeName = optional($request->route())->getName();
        $newStatus = Statuslabel::whereRaw('LOWER(name) = ?', ['new'])->first();
        $statusLabels = Statuslabel::all();
        $vendorRepairStatus = $statusLabels->first(
            fn (Statuslabel $statuslabel) => $this->isVendorRepairType($statuslabel->name)
        );
        $allowedInventoryStatusIds = $statusLabels
            ->filter(fn (Statuslabel $statuslabel) => $user->canAccessNtmClerkInventoryStatus($statuslabel))
            ->map(fn (Statuslabel $statuslabel) => (int) $statuslabel->id)
            ->all();

        if (in_array($routeName, [
            'statuslabels.index',
            'statuslabels.create',
            'statuslabels.store',
            'statuslabels.edit',
            'statuslabels.update',
            'statuslabels.destroy',
            'api.statuslabels.index',
            'api.statuslabels.store',
            'api.statuslabels.update',
            'api.statuslabels.destroy',
        ], true)) {
            abort(403);
        }

        if ($routeName === 'api.maintenances.index') {
            if (! $vendorRepairStatus) {
                abort(403);
            }

            $request->merge(['asset_maintenance_type' => $vendorRepairStatus->name]);

            return $next($request);
        }

        if (in_array($routeName, [
            'maintenances.show',
            'maintenances.edit',
            'maintenances.update',
            'maintenances.destroy',
            'maintenances.print',
            'api.maintenances.show',
            'api.maintenances.update',
            'api.maintenances.destroy',
        ], true)) {
            $maintenance = $this->maintenanceFromRequest($request);

            if (! $maintenance || ! $this->isVendorRepairType($maintenance->asset_maintenance_type)) {
                abort(403);
            }

            if ($request->exists('asset_maintenance_type')
                && (! $vendorRepairStatus
                    || ! $this->isVendorRepairType($request->input('asset_maintenance_type')))
            ) {
                abort(403);
            }

            if ($request->exists('asset_maintenance_type')) {
                $request->merge(['asset_maintenance_type' => $vendorRepairStatus->name]);
            }
        }

        if (in_array($routeName, ['maintenances.store', 'api.maintenances.store'], true)) {
            if (! $vendorRepairStatus || ! $this->isVendorRepairType($request->input('asset_maintenance_type'))) {
                abort(403);
            }

            $request->merge(['asset_maintenance_type' => $vendorRepairStatus->name]);
        }

        if ($routeName === 'home' && $newStatus) {
            return redirect()->route('statuslabels.show', $newStatus);
        }

        if ($routeName === 'hardware.index') {
            if ($newStatus) {
                return redirect()->route('statuslabels.show', $newStatus);
            }

            abort(403);
        }

        if ($routeName === 'statuslabels.show') {
            $statuslabel = $request->route('statuslabel');

            if ($statuslabel instanceof Statuslabel
                && in_array((int) $statuslabel->id, $allowedInventoryStatusIds, true)
            ) {
                return $next($request);
            }

            abort(403);
        }

        if ($routeName === 'api.statuslabels.show') {
            $statuslabel = Statuslabel::find($request->route('statuslabel_id'));

            if ($statuslabel && in_array((int) $statuslabel->id, $allowedInventoryStatusIds, true)) {
                return $next($request);
            }

            abort(403);
        }

        if (in_array($routeName, [
            'hardware.create',
            'hardware.store',
            'api.assets.store',
        ], true)) {
            if (!$newStatus) {
                abort(403);
            }

            $request->merge(['status_id' => $newStatus->id]);

            return $next($request);
        }

        if (in_array($routeName, [
            'hardware.edit',
            'hardware.update',
            'api.assets.update',
            'api.assets.put-update',
        ], true)) {
            $asset = $request->route('asset');

            if ($newStatus && $asset instanceof Asset && (int) $asset->status_id === (int) $newStatus->id) {
                $request->merge(['status_id' => $newStatus->id]);

                return $next($request);
            }

            abort(403);
        }

        if ($routeName === 'api.assets.index') {
            if (!$newStatus) {
                abort(403);
            }

            $statusId = (int) $request->input('status_id', $newStatus->id);
            if (! in_array($statusId, $allowedInventoryStatusIds, true)) {
                $statusId = (int) $newStatus->id;
            }

            $request->merge(['status_id' => $statusId]);

            return $next($request);
        }

        if (in_array($routeName, [
            'api.assets.list-upcoming',
            'api.depreciation-report.index',
        ], true)) {
            if (!$newStatus) {
                abort(403);
            }

            $request->merge(['status_id' => $newStatus->id]);

            return $next($request);
        }

        if (in_array($routeName, [
            'api.models.selectlist',
            'api.categories.selectlist',
            'api.manufacturers.selectlist',
            'api.suppliers.selectlist',
            'api.locations.selectlist',
            'api.users.selectlist',
            'api.companies.selectlist',
            'api.departments.selectlist',
            'api.statuslabels.selectlist',
            'api.statuslabels.deployable',
        ], true)) {
            return $next($request);
        }

        if ($routeName === 'assets.selectlist') {
            if (!$newStatus) {
                abort(403);
            }

            $request->merge(['status_id' => $newStatus->id]);

            return $next($request);
        }

        if ($routeName === 'clone/hardware') {
            $asset = $request->route('asset');

            if ($newStatus && $asset instanceof Asset && (int) $asset->status_id === (int) $newStatus->id) {
                return $next($request);
            }

            abort(403);
        }

        if ($routeName === 'api.assets.show') {
            $assetId = $request->route('asset_id');
            $asset = $assetId ? Asset::withTrashed()->find($assetId) : null;

            if ($asset && in_array((int) $asset->status_id, $allowedInventoryStatusIds, true)) {
                return $next($request);
            }

            abort(403);
        }

        if ($routeName === 'api.assets.licenselist') {
            $assetId = $request->route('asset_id');
            $asset = $assetId ? Asset::withTrashed()->find($assetId) : null;

            if ($asset && in_array((int) $asset->status_id, $allowedInventoryStatusIds, true)) {
                return $next($request);
            }

            abort(403);
        }

        if (in_array($routeName, [
            'assets.show.bytag',
            'api.assets.show.bytag',
            'api.assets.show.byserial',
            'findbytag/hardware',
            'findbyserial/hardware',
            'hardware.asset-details',
        ], true)) {
            $tag = $request->route('tag') ?? $request->input('assetTag');
            $serial = $request->route('any') ?? $request->input('serial');
            $assetQuery = Asset::query();

            if ($tag) {
                $assetQuery->where('asset_tag', $tag);
            } elseif ($serial) {
                $assetQuery->where('serial', $serial);
            } else {
                abort(403);
            }

            $assets = $assetQuery->get();
            if ($assets->isNotEmpty()
                && $assets->every(fn (Asset $asset) => in_array((int) $asset->status_id, $allowedInventoryStatusIds, true))) {
                return $next($request);
            }

            abort(403);
        }

        if ($routeName === 'hardware.show') {
            $asset = $request->route('asset');

            if ($asset instanceof Asset && in_array((int) $asset->status_id, $allowedInventoryStatusIds, true)) {
                return $next($request);
            }

            abort(403);
        }

        return $next($request);
    }

    private function maintenanceFromRequest(Request $request): ?AssetMaintenance
    {
        $routeValue = $request->route('maintenance')
            ?? $request->route('maintenance_id')
            ?? $request->route('assetId');

        if ($routeValue instanceof AssetMaintenance) {
            return $routeValue;
        }

        return is_numeric($routeValue) ? AssetMaintenance::find((int) $routeValue) : null;
    }

    private function isVendorRepairType(mixed $type): bool
    {
        if (! is_string($type)) {
            return false;
        }

        $normalizedName = preg_replace('/[^a-z0-9]/', '', strtolower($type));

        return $normalizedName === 'inrepairvendor';
    }
}
