<!-- Status -->
@php
    $selectedStatusId = (string) old('status_id', $item->status_id);
    $maintenanceOnlyStatusIds = array_map('strval', $maintenance_only_status_ids ?? []);
    $statusIsMaintenanceOnly = in_array($selectedStatusId, $maintenanceOnlyStatusIds, true);
@endphp
<div class="form-group {{ $errors->has('status_id') ? ' has-error' : '' }}">
    <label for="status_id" class="col-md-3 control-label">{{ trans('admin/hardware/form.status') }}</label>
    <div class="col-md-7 col-sm-11">
        <x-input.select
            name="status_id"
            id="status_select_id"
            :required="$required"
            :disabled="$statusIsMaintenanceOnly"
            class="status_id"
            style="width:100%;"
            aria-label="status_id"
        >
            @foreach($statuslabel_list as $statusId => $statusName)
                <option value="{{ $statusId }}" @selected($selectedStatusId === (string) $statusId) @disabled(in_array((string) $statusId, $maintenanceOnlyStatusIds, true))>{{ $statusName }}</option>
            @endforeach
        </x-input.select>
        @if($statusIsMaintenanceOnly)
            <input type="hidden" name="status_id" value="{{ $selectedStatusId }}">
        @endif
        {!! $errors->first('status_id', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}
    </div>
    <div class="col-md-2 col-sm-2 text-left">

        @if (!empty($checklist_button))
            <button type="button" id="status_checklist_button" class="btn btn-sm btn-primary">Checklist</button>
        @else
            @can('create', \App\Models\Statuslabel::class)
                <a href='{{ route('modal.show', 'statuslabel') }}' data-toggle="modal"  data-target="#createModal" data-select='status_select_id' class="btn btn-sm btn-primary">{{ trans('button.new') }}</a>
            @endcan
        @endif

        <span class="status_spinner" style="padding-left: 10px; color: green; display:none; width: 30px;"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> </span>

    </div>

    <div class="col-md-7 col-sm-11 col-md-offset-3" id="status_helptext">
        <p id="selected_status_status" style="display:none;"></p>
    </div>

</div>
