@extends('layouts.slaughter_master')

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css') }}">
@endsection

@section('content')

<div class="div">
    <button class="btn btn-primary " data-toggle="collapse" data-target="#import_receipts"><i
            class="fas fa-file-excel"></i> Import
        New Receipts</button>
</div>
<hr>

<!--End create product-->
<div id="import_receipts" class="row collapse">
    <hr>
    <div class="col-md-10" style="margin: 0 auto; float: none;">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Import receipts</h3>
            </div>
            <!-- /.card-header -->
            <!-- form start -->
            <form action="{{ route('receipts_import') }}" method="post" id="receipts_import" name="receipts_import"
                enctype="multipart/form-data">
                @csrf
                <div class="card-body">
                    <div class="form-group">
                        <label>Select Slaughter Date(mm/dd/yyyy):</label>
                        <div class="input-group date" id="reservationdate" data-target-input="nearest">
                            <input type="text" class="form-control datetimepicker-input" id="slaughter_date"
                                name="slaughter_date" required data-target="#reservationdate" />
                            <div class="input-group-append" data-target="#reservationdate" data-toggle="datetimepicker">
                                <div class="input-group-text"><i class="fa fa-calendar"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="farmer_import">Choose file</label>
                        <br>
                        <input type="file" name="file" id="file" required>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary float-right"><i class="fa fa-paper-plane"
                                aria-hidden="true"></i> Upload</button>
                    </div>
                </div>
                <!-- /.card-body -->
            </form> <br>
            @if(count($errors))
            <ol>
                <h6><span class="label label-danger">Errors</span></h6>
                @foreach($errors->all() as $error)
                <li> <code>{{ $error }}</code></li>
                @endforeach
            </ol>
            @endif
        </div>
    </div>
</div>
<!--End create product-->

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"></h3>
                <h3 class="card-title"> Imported Receipts Entries | <span id="subtext-h1-title"><small> Showing <strong>{{ $filter? : "Last 100" }}</strong> entries</small> </span></h3>
            </div>
            <!-- /.card-header -->
            <div class="card-body">
                <div class="hidden" hidden>{{ $i = 1 }}</div>
                <div class="table-responsive">
                    <table id="example1" class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Receipt No</th>
                                <th>Vendor No</th>
                                <th>Vendor Name</th>
                                <th>Item Code </th>
                                <th>Description </th>
                                <th>Qty Received</th>
                                <th>Slaughter Date</th>
                                <th>Importing Date</th>
                            </tr>
                        </thead>
                        <tfoot>
                            <tr>
                                <th>#</th>
                                <th>Receipt No</th>
                                <th>Vendor No</th>
                                <th>Vendor Name</th>
                                <th>Item Code </th>
                                <th>Description </th>
                                <th>Qty Received</th>
                                <th>Slaughter Date</th>
                                <th>Importing Date</th>
                            </tr>
                        </tfoot>
                        <tbody>
                            @foreach($receipts as $data)
                            <tr>
                                <td>{{ $i++ }}</td>
                                <td>{{ $data->receipt_no }}</td>
                                <td>{{ $data->vendor_no }}</td>
                                <td>{{ $data->vendor_name }}</td>
                                <td>{{ $data->item_code }}</td>
                                <td>{{ $data->description }}</td>
                                <td>{{ $data->received_qty }}</td>
                                <td>{{ $helpers->dateToHumanFormat($data->slaughter_date) }}</td>
                                <td>{{ $helpers->shortDateTime($data->created_at) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- /.card-body -->
        </div>
        <!-- /.card -->
    </div>
    <!-- /.col -->
</div>
@endsection

@section('scripts')
<script src="{{ asset('assets/plugins/moment/moment.min.js') }}"></script>
<script src="{{ asset('assets/plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js') }}"></script>
<script>
    $('#reservationdate').datetimepicker({
        format: 'L',
        minDate: moment().startOf('day'),
    });
</script>
@endsection
