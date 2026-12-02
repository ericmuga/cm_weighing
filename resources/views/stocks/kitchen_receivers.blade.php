@extends('layouts.stocks_master')

@section('content')
@if($errors->any())
    <div class="alert alert-danger mx-4 mt-4">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card m-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h3 class="card-title">{{ $title }}</h3>
        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#receiverModal">
            <i class="fa fa-plus mr-1"></i> Add receiver
        </button>
    </div>
    <div class="card-body table-responsive">
        <table id="example1" class="table table-striped table-bordered table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Employee No.</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th class="no-export no-sort">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($receivers as $receiver)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $receiver->name }}</td>
                        <td>{{ $receiver->employee_number ?: 'N/A' }}</td>
                        <td>
                            <span class="badge badge-{{ $receiver->active ? 'success' : 'secondary' }}">
                                {{ $receiver->active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td>{{ $helpers->dateToHumanFormat($receiver->updated_at) }}</td>
                        <td class="text-nowrap">
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                data-id="{{ $receiver->id }}"
                                data-name="{{ $receiver->name }}"
                                data-employee-number="{{ $receiver->employee_number }}"
                                data-active="{{ $receiver->active ? '1' : '0' }}"
                                data-action="{{ route('kitchen_receivers_update', $receiver) }}"
                                onclick="editReceiver(this)"
                            >
                                <i class="fa fa-edit"></i>
                            </button>
                            <form action="{{ route('kitchen_receivers_destroy', $receiver) }}" method="POST" class="d-inline"
                                onsubmit="return confirm('Delete or deactivate this receiver?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="receiverModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form id="receiver-form" class="modal-content" action="{{ route('kitchen_receivers_store') }}" method="POST">
            @csrf
            <input type="hidden" name="_method" id="receiver-method" value="POST">
            <div class="modal-header">
                <h5 class="modal-title" id="receiver-modal-title">Add kitchen receiver</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="receiver-name">Name</label>
                    <input type="text" class="form-control" id="receiver-name" name="name" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label for="receiver-employee-number">Employee No.</label>
                    <input type="text" class="form-control" id="receiver-employee-number" name="employee_number" maxlength="50">
                </div>
                <div class="form-group">
                    <label for="receiver-identity-number">ID / verification number</label>
                    <input type="password" class="form-control" id="receiver-identity-number" name="identity_number"
                        minlength="4" maxlength="100" autocomplete="new-password" required>
                    <small id="identity-help" class="form-text text-muted">This value is stored as a one-way hash and cannot be viewed later.</small>
                </div>
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" id="receiver-active" name="active" value="1" checked>
                    <label class="form-check-label" for="receiver-active">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save receiver</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    $('#receiverModal').on('hidden.bs.modal', function () {
        const form = document.getElementById('receiver-form');
        form.reset();
        form.action = @json(route('kitchen_receivers_store'));
        document.getElementById('receiver-method').value = 'POST';
        document.getElementById('receiver-modal-title').textContent = 'Add kitchen receiver';
        document.getElementById('receiver-identity-number').required = true;
        document.getElementById('receiver-active').checked = true;
    });

    function editReceiver(button) {
        const form = document.getElementById('receiver-form');
        form.action = button.dataset.action;
        document.getElementById('receiver-method').value = 'PUT';
        document.getElementById('receiver-modal-title').textContent = 'Edit kitchen receiver';
        document.getElementById('receiver-name').value = button.dataset.name;
        document.getElementById('receiver-employee-number').value = button.dataset.employeeNumber || '';
        document.getElementById('receiver-identity-number').required = false;
        document.getElementById('receiver-active').checked = button.dataset.active === '1';
        $('#receiverModal').modal('show');
    }
</script>
@endsection
