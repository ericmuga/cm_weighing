@extends('layouts.QA_master')

@section('content')
<style>
    .qa-metric {
        display: flex; flex-direction: column; justify-content: center;
        height: 100%; padding: .6rem .9rem;
        background: #fff; border: 1px solid #e3e6ea; border-left: 4px solid var(--qa-accent);
        border-radius: .4rem; color: inherit; text-decoration: none;
        transition: box-shadow .15s ease, transform .15s ease;
    }
    a.qa-metric:hover { color: inherit; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,.08); transform: translateY(-1px); }
    .qa-metric.active { background: color-mix(in srgb, var(--qa-accent) 8%, #fff); box-shadow: 0 0 0 1px var(--qa-accent); }
    .qa-metric-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: #6c757d; }
    .qa-metric-label i { color: var(--qa-accent); }
    .qa-metric-value { font-size: 1.6rem; font-weight: 600; line-height: 1.2; color: #343a40; }
    .qa-metric-total      { --qa-accent: #6c757d; }
    .qa-metric-graded     { --qa-accent: #28a745; }
    .qa-metric-pending    { --qa-accent: #ffc107; }
    .qa-metric-downgraded { --qa-accent: #dc3545; }
    .qa-metrics-progress  { height: 4px; }
    .qa-metric-sub {
        margin-left: .6rem; padding-left: .6rem; border-left: 1px solid #dee2e6;
        font-size: .85rem; font-weight: 500; color: #495057; white-space: nowrap;
    }
    .qa-metric-sub i { color: #17a2b8; font-size: .75rem; margin-right: .15rem; }
    .qa-metric-weighbar { display: flex; height: 3px; margin-top: .35rem; background: #eef0f2; }
    .qa-metric-weighbar .progress-bar { background: #17a2b8; }
    .qa-metrics-date input[type="date"] { width: auto; }
    /* Rows where QA saved some parameters but the scorecard still needs the rest */
    table.table tbody tr.qa-row-waiting,
    table.table-striped tbody tr.qa-row-waiting:nth-of-type(odd) { background-color: #fff4e5; }
    table.table tbody tr.qa-row-waiting > td:first-child { box-shadow: inset 4px 0 0 #fd7e14; }
    .badge-waiting { background: #fd7e14; color: #fff; }
    .qa-legend-swatch { display: inline-block; width: .9rem; height: .9rem; vertical-align: -2px;
        background: #fff4e5; box-shadow: inset 4px 0 0 #fd7e14; border: 1px solid #f3d3a8; margin-right: .3rem; }
</style>
<div class="container-fluid">
    <div class="card">
            <div class="card-header row align-items-center">
                <div class="col-12 text-right">
                    <button type="button" class="btn btn-outline-success btn-sm mr-1" id="btn-qa-report">
                        <i class="fas fa-file-excel"></i> QA Report
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btn-slaughter-report">
                        <i class="fas fa-chart-bar"></i> Summary Report
                    </button>
                    <br>
                    <span class="text-danger" id="err"></span>
                    <span class="text-success" id="succ"></span>
                </div>
            </div>
            <!-- /.card-header -->
            <div class="card-body">
                @php
                    $gradedPct = $metrics['total'] > 0 ? round($metrics['graded'] / $metrics['total'] * 100) : 0;
                    $weighedPct = $metrics['total'] > 0 ? min(100, round($metrics['weighed'] / $metrics['total'] * 100)) : 0;
                    $filterUrl = fn ($s) => route('qa_grading_v2', array_filter(['status' => $s, 'date' => $metricsDate->toDateString()]));
                    $dayLabel = $metricsDate->isToday() ? 'Today' : $helpers->dateToHumanFormat($metricsDate);
                @endphp
                <div class="qa-metrics mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                        {{-- Today by default; picking a date reloads the bar (and table) for that day --}}
                        <form method="GET" action="{{ route('qa_grading_v2') }}" class="form-inline qa-metrics-date">
                            @if($status)
                                <input type="hidden" name="status" value="{{ $status }}">
                            @endif
                            <span class="text-muted small text-uppercase font-weight-bold mr-2">
                                <i class="far fa-calendar-alt mr-1"></i>{{ $metricsDate->isToday() ? 'Today' : 'Showing' }}
                            </span>
                            <input type="date" name="date" class="form-control form-control-sm"
                                value="{{ $metricsDate->toDateString() }}" max="{{ today()->toDateString() }}"
                                onchange="this.form.submit()" aria-label="Metrics date">
                            @unless($metricsDate->isToday())
                                <a href="{{ route('qa_grading_v2', array_filter(['status' => $status])) }}" class="btn btn-sm btn-link">Back to today</a>
                            @endunless
                        </form>
                        <span class="text-muted small"><span id="metric-pct">{{ $gradedPct }}</span>% graded</span>
                    </div>
                    <div class="row">
                        <div class="col-6 col-md-3 mb-2">
                            <a href="{{ $filterUrl(null) }}" class="qa-metric qa-metric-total {{ $singleDay && !$status ? 'active' : '' }}">
                                <span class="qa-metric-label">Total carcasses</span>
                                <span class="d-flex align-items-baseline flex-wrap">
                                    <span class="qa-metric-value" id="metric-total">{{ $metrics['total'] }}</span>
                                    <span class="qa-metric-sub" title="Carcasses weighed on this day">
                                        <i class="fas fa-weight-hanging"></i> {{ $metrics['weighed'] }} weighed
                                    </span>
                                </span>
                                <span class="progress qa-metric-weighbar" title="{{ $weighedPct }}% weighed">
                                    <span class="progress-bar" style="width: {{ $weighedPct }}%"></span>
                                </span>
                            </a>
                        </div>
                        <div class="col-6 col-md-3 mb-2">
                            <a href="{{ $filterUrl('graded') }}" class="qa-metric qa-metric-graded {{ $singleDay && $status === 'graded' ? 'active' : '' }}">
                                <span class="qa-metric-label"><i class="fas fa-check-circle"></i> Graded</span>
                                <span class="qa-metric-value" id="metric-graded">{{ $metrics['graded'] }}</span>
                            </a>
                        </div>
                        <div class="col-6 col-md-3 mb-2">
                            <a href="{{ $filterUrl('pending') }}" class="qa-metric qa-metric-pending {{ $singleDay && $status === 'pending' ? 'active' : '' }}">
                                <span class="qa-metric-label"><i class="fas fa-hourglass-half"></i> Pending</span>
                                <span class="qa-metric-value" id="metric-pending">{{ $metrics['pending'] }}</span>
                            </a>
                        </div>
                        <div class="col-6 col-md-3 mb-2">
                            <div class="qa-metric qa-metric-downgraded">
                                <span class="qa-metric-label"><i class="fas fa-arrow-down"></i> Downgraded</span>
                                <span class="qa-metric-value" id="metric-downgraded">{{ $metrics['downgraded'] }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="progress qa-metrics-progress">
                        <div class="progress-bar bg-success" id="metric-progress" role="progressbar"
                            style="width: {{ $gradedPct }}%" aria-valuenow="{{ $gradedPct }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>

                @if($status || $singleDay)
                    <div class="mb-3">
                        <span class="badge badge-light border px-2 py-1">
                            Filter: {{ $singleDay ? $dayLabel : 'Last 2 days' }}{{ $status ? ' · ' . ucfirst($status) : '' }}
                        </span>
                        <a href="{{ route('qa_grading_v2') }}" class="small ml-2"><i class="fas fa-times"></i> Clear filter</a>
                    </div>
                @endif

                @if(isset($unmatched_weighins) && $unmatched_weighins->isNotEmpty())
                    <div class="alert alert-warning">
                        <strong><i class="fas fa-exclamation-triangle"></i> {{ $unmatched_weighins->count() }} carcass(es) weighed {{ !$singleDay ? 'in the last 2 days' : ($metricsDate->isToday() ? 'today' : 'on ' . $dayLabel) }} have no matching grading record.</strong>
                        This usually means more animals were weighed against a receipt than its declared quantity — check the receipt's received_qty. These carcasses are weighed but cannot be graded until fixed.
                        <div class="table-responsive mt-2">
                            <table class="table table-sm table-bordered mb-0 bg-white">
                                <thead>
                                    <tr>
                                        <th>Receipt No.</th>
                                        <th>Agg No</th>
                                        <th>Item Code</th>
                                        <th>Vendor</th>
                                        <th>Settlement Weight</th>
                                        <th>Weighed On</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($unmatched_weighins as $row)
                                        <tr>
                                            <td>{{ $row->receipt_no }}</td>
                                            <td>{{ $row->agg_no }}</td>
                                            <td>{{ $row->item_code }}</td>
                                            <td>{{ $row->vendor_no }} — {{ $row->vendor_name }}</td>
                                            <td>{{ $row->settlement_weight !== null ? number_format($row->settlement_weight, 2) : '--' }}</td>
                                            <td>{{ $helpers->shortDateTime($row->created_at) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
                <div class="hidden" hidden>{{ $i = 1 }}</div>
                {{-- Sits right above the table it describes, below the metrics bar --}}
                <h1 class="card-title mb-2 float-none">Grading Work Sheet V2 | <span id="subtext-h1-title"><small> showing
                            <strong>{{ !$singleDay ? "Yesterday's & Today's" : ($metricsDate->isToday() ? "Today's" : $helpers->dateToHumanFormat($metricsDate)) }}</strong>
                            {{ $status ? $status : '' }} entries</small></span></h1>
                <div class="small text-muted mb-2">
                    <span class="mr-3"><span class="qa-legend-swatch"></span>Waiting for parameters — QA saved some, the system needs the rest to grade</span>
                    <span class="mr-3"><i class="fas fa-lock text-secondary mr-1"></i>Locked {{ $editMinutes }} minutes after first grading{{ $canReopen ? ' — you can reopen it' : ' — ask a grading approver to reopen it' }}</span>
                    <span><span class="badge badge-dark mr-1">heavy</span>Beef over {{ rtrim(rtrim(number_format($beefHeavyKg, 1, '.', ''), '0'), '.') }}kg — graded as the top weight band, please check</span>
                </div>
                <div class="table-responsive">
                    <table id="example1" class="table table-bordered table-striped " width="100%">
                        <thead>
                            <tr>
                                <th>Sno</th>
                                <th>Agg No </th>
                                <th>Receipt No.</th>
                                <th>Item Code</th>
                                <th>Item Name</th>
                                <th>Vendor No</th>
                                <th>Settlement</th>
                                <th>Weight Classification</th>
                                <th>Grading Status</th>
                                <th>QA Classification</th>
                                <th>Auto Suggestion</th>
                                <th>Downgraded?</th>
                                <th>Slaughter Date</th>
                                <th>Graded By</th>
                            </tr>
                        </thead>
                        <tfoot>
                            <tr>
                                <th>Sno</th>
                                <th>Agg No </th>
                                <th>Receipt No.</th>
                                <th>Item Code</th>
                                <th>Item Name</th>
                                <th>Vendor No</th>
                                <th>Settlement</th>
                                <th>Weight Classification</th>
                                <th>Grading Status</th>
                                <th>QA Classification</th>
                                <th>Auto Suggestion</th>
                                <th>Downgraded?</th>
                                <th>Slaughter Date</th>
                                <th>Graded By</th>
                            </tr>
                        </tfoot>
                        <tbody>
                            @foreach($grading_data as $data)
                                {{-- data-today = "counts toward the metrics bar's day" (today, or the selected date) --}}
                                <tr data-today="{{ \Carbon\Carbon::parse($data->slaughter_date)->isSameDay($metricsDate) ? 1 : 0 }}"
                                    data-graded="{{ $data->graded_by !== null ? 1 : 0 }}"
                                    data-downgraded="{{ $data->is_downgraded == 1 ? 1 : 0 }}"
                                    class="{{ $data->waiting_for ? 'qa-row-waiting' : '' }}">
                                    <td>{{ $data->id }}</td>
                                    <td>{{ $data->agg_no }}</td>
                                    <td>{{ $data->receipt_no }}</td>
                                    <td>{{ $data->item_code }}</td>
                                    <td>{{ $data->description }}</td>
                                    <td>{{ $data->vendor_no }}</td>
                                    <td>{{ number_format($data->settlement_weight, 2) }}</td>                                  

                                    <td>{{ $data->weigh_classification_code ?? '--' }}</td>

                                    @php
    $tdAttrs = 'class="gradingShow"'
        .' data-agg_no="'.$data->agg_no.'"'
        .' data-item_code="'.$data->item_code.'"'
        .' data-id="'.$data->id.'"'
        .' data-settlement_weight="'.$data->settlement_weight.'"'
        .' data-item_name="'.$data->description.'"'
        .' data-vendor="'.$data->vendor_no.'"'
        .' data-classification="'.($data->qa_classification ?? '').'"'
        .' data-dentition="'.($data->dentition ?? '').'"'
        .' data-fat_cover="'.($data->fat_cover ?? '').'"'
        .' data-fat_color="'.($data->fat_color ?? '').'"'
        .' data-meat_color="'.($data->meat_color ?? '').'"'
        .' data-bruising="'.($data->bruising ?? '').'"'
        .' data-muscle="'.($data->muscle_conformation ?? '').'"'
        .' data-narration="'.e($data->narration ?? '').'"'
        .' data-dead="'.($data->dead_before_slaughter === null ? '' : (int) $data->dead_before_slaughter).'"'
        .' data-locked="'.($data->locked ? 1 : 0).'"'
        .' data-closes_at="'.e($data->closes_at ?? '').'"';
@endphp

                                    @if($data->qa_classification == null && !$data->settlement_weight)
                                        <td {!! $tdAttrs !!}><a href="#" class="text-warning">
                                            <i class="fas fa-exclamation-circle"></i> QA &amp; Wght pending <i class="fas fa-arrow-right"></i></a>
                                        </td>
                                    @elseif($data->qa_classification == null)
                                        <td {!! $tdAttrs !!}><a href="#" class="text-info">
                                            <i class="fas fa-clipboard-check"></i> QA pending <i class="fas fa-arrow-right"></i></a>
                                        </td>
                                    @else
                                        <td {!! $tdAttrs !!}>
                                            @if($data->locked)
                                                <a href="#" class="text-secondary" title="Locked at {{ $data->closes_at }}"><i class="fas fa-lock"></i> graded, locked</a>
                                            @else
                                                <a href="#" class="text-success" title="Can be changed until {{ $data->closes_at }}"><i class="fas fa-check-circle"></i> graded <i class="fas fa-arrow-right"></i></a>
                                            @endif
                                        </td>
                                    @endif

                                    @if($data->qa_classification == 1)
                                        <td>Premium</td>
                                    @elseif($data->qa_classification == 2)
                                        <td>High Grade</td>
                                    @elseif($data->qa_classification == 3)
                                        <td>Commercial</td>
                                    @elseif($data->qa_classification == 4)
                                        <td>Poor C</td>
                                    @elseif($data->qa_classification == 5)
                                        <td>1st grade</td>
                                    @elseif($data->qa_classification == 6)
                                        <td>2nd grade</td>
                                    @elseif($data->qa_classification == 7)
                                        <td>Class R</td>
                                    @elseif($data->qa_classification == 8)
                                        <td>FAQ</td>
                                    @elseif($data->qa_classification == 9)
                                        <td>Standard</td>
                                    @elseif($data->qa_classification == 10)
                                        <td class="text-danger font-weight-bold">Condemned
                                            @if($data->dead_before_slaughter)<div class="small font-weight-normal">Dead before slaughter</div>@endif
                                        </td>
                                    @else
                                        <td>---</td>
                                    @endif

                                    <td class="auto-suggestion-cell" data-id="{{ $data->id }}">
                                        @if($data->waiting_for)
                                            <span class="badge badge-waiting" title="Still needed: {{ implode(', ', $data->waiting_for) }}">
                                                waiting for {{ count($data->waiting_for) }} parameter{{ count($data->waiting_for) > 1 ? 's' : '' }}</span>
                                            <div class="small text-muted">{{ implode(', ', $data->waiting_for) }}</div>
                                        @elseif($data->auto_classification ?? null)
                                            @if(($data->auto_classification) === 'Condemned')
                                                <span class="text-danger font-weight-bold">{{ $data->auto_classification }}</span>
                                            @else
                                                {{ $data->auto_classification }}
                                            @endif
                                            @if($data->awaiting_weight ?? false)
                                                <span class="badge badge-info" title="Provisional &mdash; settlement weight isn't recorded yet; weight can only lower this grade, never raise it">awaiting weight</span>
                                            @elseif($data->is_indeterminate ?? false)
                                                <span class="badge badge-warning" title="Could not be auto-graded with confidence &mdash; please review">flagged</span>
                                            @endif
                                            @if($data->item_code === 'BG1021' && $data->settlement_weight > $beefHeavyKg)
                                                <span class="badge badge-dark" title="Over the heavy limit &mdash; graded as the top weight band; QA can override">heavy</span>
                                            @endif
                                        @else
                                            <span class="text-muted">--</span>
                                        @endif
                                    </td>

                                    @if($data->is_downgraded === null)
                                        <td class="downgraded-cell"><span class="badge badge-secondary">--</span></td>
                                    @elseif($data->is_downgraded == 0)
                                        <td class="downgraded-cell"><span class="badge badge-success">No</span></td>
                                    @else
                                        <td class="downgraded-cell"><span class="badge badge-danger">Yes</span></td>
                                    @endif

                                    <td>{{ date('d-m-Y', strtotime($data->slaughter_date)) }}</td>
                                    @php $lines = $history[$data->id] ?? collect(); @endphp
                                    <td class="graded-by-cell" data-id="{{ $data->id }}">
                                        <span class="graded-by-name">{{ $data->graded_by_name ?? ($data->graded_by ? '#'.$data->graded_by : '--') }}</span>
                                        <details class="small grading-history" @if($lines->isEmpty()) hidden @endif>
                                            <summary><span class="history-count">{{ $lines->count() }}</span> change(s)</summary>
                                            <ul class="pl-3 mb-0">
                                                @foreach($lines as $line)
                                                    <li>{{ \Carbon\Carbon::parse($line->created_at)->format('d-m H:i') }} {{ $line->username ?? '?' }}:
                                                        @if($line->action === 'reopened')
                                                            <em>reopened</em>
                                                        @else
                                                            {{ $line->action }} {{ $classNames[$line->qa_classification] ?? '--' }}{{ $line->dead_before_slaughter ? ' (dead before slaughter)' : '' }}
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- /.card-body -->
        <!-- /.card -->
    </div>
    <!-- /.col -->
</div>

<div id="gradingShow" class="modal fade" role="dialog">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form id="form-grading-slaughter" class="form-prevent-multiple-submits"
                action="{{ route('qa_update_grading_v2') }}" method="post">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Grading For Carcass No: <strong><input
                                style="border:none" type="text" id="agg_no" name="agg_no" value="" readonly></strong>
                    </h5>
                    <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row text-center form-group">
                        <div class="col-md-3">
                            <label for="exampleInputPassword1">Vendor Number</label>
                            <input type="text" style="text-align: center" class="form-control" value="" id="vendor_no"
                                placeholder="" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="exampleInputPassword1">Item Code</label>
                            <input type="text" style="text-align: center" class="form-control" value="" id="item_code"
                                placeholder="" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="exampleInputPassword1">Item Description</label>
                            <input type="text" style="text-align: center" class="form-control" value="" id="item_name"
                                placeholder="" readonly>
                        </div>
                        <div class="col-md-3">
                            <label for="exampleInputPassword1">Settlement Weight</label>
                            <input type="text" style="text-align: center" class="form-control" id="settlement_weight"
                                placeholder="" readonly>
                        </div>
                    </div>
                    <div class="row text-center form-group">
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Dentition</label>
                            <select class="form-control select2 params" name="dentition" id="dentition">
                                <option value="" selected> Select an option </option>
                                <option value="1">Full mouth </option>
                                <option value="2">3 pairs </option>
                                <option value="3">2 pairs </option>
                                <option value="4">1 pair </option>
                                <option value="5">Milk Teeth </option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Fat Cover</label>
                            <select class="form-control select2 params" name="fat_cover" id="fat_cover">
                                <option disabled selected> select an option </option>
                                <option value="4">Marbling</option>
                                <option value="1">Good </option>
                                <option value="2">Fair </option>
                                <option value="3">inadequate </option>
                                <option value="0">None </option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Fat Color</label>
                            <select class="form-control select2 params" name="fat_color" id="fat_color">
                                <option disabled selected> select an option </option>
                                <option value="1">Cream white </option>
                                <option value="3">Light yellow </option>
                                <option value="2">Deep yellow </option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Meat Color</label>
                            <select class="form-control select2 params" name="meat_color" id="meat_color">
                                <option disabled selected> select an option </option>
                                <option value="1">Bright red </option>
                                <option value="2">Dark </option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Bruising</label>
                            <select class="form-control select2 params" name="bruising" id="bruising">
                                <option disabled selected> select an option </option>
                                <option value="0">No Bruises </option>
                                <option value="1">Mild </option>
                                <option value="3">Severe </option>
                                <option value="4">Detained</option>
                                <option value="5">Condemned</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="email" class="col-form-label">Muscles</label>
                            <select class="form-control select2 params" name="muscle" id="muscle">
                                <option disabled selected> select an option </option>
                                <option value="1">Well finished </option>
                                <option value="2">Fairly conformed </option>
                                <option value="3">Poorly conformed </option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="email" class="col-form-label">Classification</label>
                        <select class="form-control select2 params" name="fat_group" id="fat_group" required>
                            
                        </select>
                        <small id="autoGradeHint" class="form-text text-muted"></small>
                    </div>
                    <div class="form-group" id="deadBeforeSlaughterGroup" style="display:none">
                        <label class="col-form-label d-block">Condemned: was the animal dead before slaughter?</label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input params" type="radio" name="dead_before_slaughter" id="dead_yes" value="1">
                            <label class="form-check-label" for="dead_yes">Yes, dead before slaughter</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input params" type="radio" name="dead_before_slaughter" id="dead_no" value="0">
                            <label class="form-check-label" for="dead_no">No</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="exampleInputIdNumber">Narration (<em>optional</em>) </label>
                        <input type="text" class="form-control params" id="narration" name="narration" value="">
                    </div>
                    <input type="hidden" id="item_id" name="item_id" value="">
                </div>{{-- /modal-body --}}
                <div class="modal-footer">
                    <div class="form-group">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-warning btn-lg btn-prevent-multiple-submits">
                            <i class="fa fa-paper-plane" aria-hidden="true"></i> Update
                        </button>
                    </div>
                </div>
            </form>
        </div>{{-- /modal-content --}}
    </div>
</div>

<!-- QA Grading Report Modal -->
<div class="modal fade" id="qaGradingReportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="{{ route('qa_grading_report_export') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-excel text-success"></i> QA Grading Report</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Per-carcass grading details: vendor, carcass no, QA parameters, grade and narration.</p>
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label>From Date</label>
                            <input type="date" class="form-control" name="from_date" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label>To Date</label>
                            <input type="date" class="form-control" name="to_date" required>
                        </div>
                        <div class="form-group col-md-12">
                            <label>Vendor No <em>(optional)</em></label>
                            <input type="text" class="form-control" name="vendor_no" placeholder="e.g. BT00995, BT01137">
                            <small class="form-text text-muted">Leave blank for all vendors. Separate multiple vendor numbers with commas.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-download"></i> Export Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Slaughter Grading Summary Report Modal -->
<div class="modal fade" id="slaughterGradingReportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="{{ route('slaughter_grading_report_export') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-chart-bar text-primary"></i> Slaughter Grading Summary</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Summary per vendor/receipt: qty supplied, total CDW, grading breakdown and downgrade count.</p>
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label>From Date</label>
                            <input type="date" class="form-control" name="from_date" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label>To Date</label>
                            <input type="date" class="form-control" name="to_date" required>
                        </div>
                        <div class="form-group col-md-12">
                            <label>Vendor No <em>(optional)</em></label>
                            <input type="text" class="form-control" name="vendor_no" placeholder="e.g. BT00995, BT01137">
                            <small class="form-text text-muted">Leave blank for all vendors. Separate multiple vendor numbers with commas.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-download"></i> Export Excel</button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
    // Mirrors app/Models/CarcassGradingService.php — beef (BG1021) only. Keep
    // both in sync if the scorecard in "Grading template formulation (2).xlsx"
    // ever changes; the server recomputes and is authoritative on save, this
    // is purely for the live preview in the modal.
    // Weights, points and bands from QA > Settings (GradingSetting), shared by both scorecards.
    var GRADING_SETTINGS = @json(\App\Models\GradingSetting::all());

    var CarcassGrading = (function () {
        var S = GRADING_SETTINGS;
        var GRADE_BANDS = {
            1: { tier: 5, min: S.beef_band_premium_min,    max: S.beef_band_premium_max },    // Premium
            2: { tier: 4, min: S.beef_band_highgrade_min,  max: S.beef_band_highgrade_max },  // High Grade
            8: { tier: 3, min: S.beef_band_faq_min,        max: S.beef_band_faq_max },        // FAQ
            9: { tier: 2, min: S.beef_band_standard_min,   max: S.beef_band_standard_max },   // Standard
            3: { tier: 1, min: S.beef_band_commercial_min, max: S.beef_band_commercial_max }, // Commercial
            4: { tier: 0, min: S.beef_band_poorc_min,      max: S.beef_band_poorc_max }       // Poor C
        };
        var WEIGHT_BANDS = [
            { min: S.beef_premium_min_weight,   tier: 5 }, // Premium
            { min: S.beef_highgrade_min_weight, tier: 4 }, // High Grade
            { min: S.beef_faq_min_weight,       tier: 3 }, // FAQ
            { min: S.beef_standard_min_weight,  tier: 2 }, // Standard
            { min: 0,                           tier: 1 }  // Commercial
        ];
        var MAX_WEIGHT = S.beef_max_weight; // above it: graded as the top band, marked heavy.
        var POINTS = {
            dentition:  { 1: 1, 2: 2, 3: 3, 4: 3, 5: 3 },
            fat_cover:  { 4: 4, 1: 3, 2: 2, 3: 1, 0: 0 },
            fat_color:  { 1: 3, 3: 2, 2: 1 },
            meat_color: { 1: 2, 2: 1 },
            bruising:   { 0: 3, 1: 2, 3: 1, 4: 1, 5: 0 },
            muscle:     { 1: 3, 2: 2, 3: 1 }
        };
        var LABELS = { 1: 'Premium', 2: 'High Grade', 8: 'FAQ', 9: 'Standard', 3: 'Commercial', 4: 'Poor C', 10: 'Condemned' };
        // Hard-override option values — bypass verdict1/verdict2 scoring
        // entirely (see resolveOverride below).
        var FAT_COVER_NONE = 0, FAT_COVER_INADEQUATE = 3, FAT_COLOR_DEEP_YELLOW = 2,
            BRUISING_MILD = 1, BRUISING_SEVERE = 3, BRUISING_DETAINED = 4, BRUISING_CONDEMNED = 5,
            MUSCLE_POOR = 3, CONDEMNED = 10;

        function scoreAttributes(attrs) {
            var total = 0, missing = [];
            Object.keys(POINTS).forEach(function (field) {
                var raw = attrs[field];
                if (raw === undefined || raw === null || raw === '') { missing.push(field); return; }
                var val = parseInt(raw, 10);
                if (!(val in POINTS[field])) { missing.push(field); return; }
                total += POINTS[field][val];
            });
            return { verdict1: missing.length ? null : total, missing: missing };
        }

        // Above MAX_WEIGHT still counts as the top band (graded, marked heavy).
        function weightTier(weight) {
            for (var i = 0; i < WEIGHT_BANDS.length; i++) {
                if (weight >= WEIGHT_BANDS[i].min) return WEIGHT_BANDS[i].tier;
            }
            return 1;
        }

        function gradeForTier(tier) {
            var found = 4;
            Object.keys(GRADE_BANDS).forEach(function (g) {
                if (GRADE_BANDS[g].tier === tier) found = parseInt(g, 10);
            });
            return found;
        }

        function intOrNull(v) {
            return (v === undefined || v === null || v === '') ? null : parseInt(v, 10);
        }

        // Hard overrides — unconditional, don't need weight, worst-first so
        // the most severe one wins when several apply at once.
        function resolveOverride(attrs) {
            var bruising = intOrNull(attrs.bruising);
            var muscle = intOrNull(attrs.muscle);
            var fatCover = intOrNull(attrs.fat_cover);
            var fatColor = intOrNull(attrs.fat_color);

            if (bruising === BRUISING_CONDEMNED) return CONDEMNED;
            if (bruising === BRUISING_DETAINED || bruising === BRUISING_SEVERE || muscle === MUSCLE_POOR) return 4; // Poor C
            if (fatCover === FAT_COVER_NONE || fatCover === FAT_COVER_INADEQUATE
                || fatColor === FAT_COLOR_DEEP_YELLOW || bruising === BRUISING_MILD) return 3; // Commercial
            return null;
        }

        function compute(attrs, weight) {
            var scored = scoreAttributes(attrs);
            var result = {
                verdict1: scored.verdict1, verdict2: null, classification: null,
                is_indeterminate: false, awaiting_weight: false, is_override: false,
                candidates: [], missing: scored.missing
            };

            var hasWeight = !!weight && weight > 0;
            var wTier = hasWeight ? weightTier(weight) : null;
            if (hasWeight && wTier !== null && scored.verdict1 !== null) {
                result.verdict2 = scored.verdict1 + wTier;
            }

            var override = resolveOverride(attrs);
            if (override !== null) {
                result.classification = override;
                result.is_override = true;
                return result;
            }

            if (scored.verdict1 === null) return result;

            var candidates = [];
            Object.keys(GRADE_BANDS).forEach(function (g) {
                g = parseInt(g, 10);
                var band = GRADE_BANDS[g];
                if (scored.verdict1 >= band.min && scored.verdict1 <= band.max) candidates.push(g);
            });
            candidates.sort(function (a, b) { return GRADE_BANDS[b].tier - GRADE_BANDS[a].tier; });
            result.candidates = candidates;

            if (!candidates.length) {
                result.classification = 4;
                result.is_indeterminate = true;
                return result;
            }

            // Weight is now mandatory to finalize a normal-path grade —
            // without it, offer the best-case candidate as a provisional
            // suggestion only.
            if (!hasWeight) {
                result.classification = candidates[0];
                result.awaiting_weight = true;
                return result;
            }

            if (candidates.length === 1) {
                var grade = candidates[0];
                if (wTier < GRADE_BANDS[grade].tier) grade = gradeForTier(wTier);
                result.classification = grade;
                return result;
            }

            var supported = candidates.filter(function (g) { return GRADE_BANDS[g].tier <= wTier; });
            if (supported.length) {
                supported.sort(function (a, b) { return GRADE_BANDS[b].tier - GRADE_BANDS[a].tier; });
                result.classification = supported[0];
                return result;
            }

            // Weight rules out every tied candidate (it's below all of them)
            // — weight is the supreme verdict, so it resolves the grade
            // directly. Decisive, not ambiguous — no is_indeterminate flag.
            result.classification = gradeForTier(wTier);
            return result;
        }

        return {
            compute: compute, LABELS: LABELS,
            OVERRIDE_HINT: 'forced by a hard rule (Detained / poorly conformed muscle / no fat cover)'
        };
    })();

    // Mirrors app/Models/LambGradingService.php — lamb (BG1900) only. Keep in
    // sync with it; the server is authoritative on save.
    var LambGrading = (function () {
        var S = GRADING_SETTINGS;
        // Verdict 2 bands, best first — Class 2 wins any overlap with Class R.
        var GRADE_BANDS = [
            { grade: 5, min: S.lamb_band_c1_min, max: S.lamb_band_c1_max }, // Class 1
            { grade: 6, min: S.lamb_band_c2_min, max: S.lamb_band_c2_max }, // Class 2
            { grade: 7, min: S.lamb_band_r_min,  max: S.lamb_band_r_max }   // Class R
        ];
        var POINTS = {
            fat_cover:  { 1: 3, 2: 2, 3: 1 },
            bruising:   { 0: 3, 1: 2, 3: 1, 4: 1, 5: 0 },
            fat_color:  { 1: 3, 3: 2, 2: 1 },
            meat_color: { 1: 2, 2: 1 },
            muscle:     { 1: 3, 2: 2, 3: 1 }
        };
        var LABELS = { 5: '1st Grade', 6: '2nd Grade', 7: 'Class R', 10: 'Condemned' };
        var MIN_WEIGHT = S.lamb_min_weight, CLASS1_MIN_WEIGHT = S.lamb_class1_min_weight, MAX_WEIGHT = S.lamb_max_weight;

        function intOrNull(v) {
            return (v === undefined || v === null || v === '') ? null : parseInt(v, 10);
        }

        function weightPoints(weight) {
            if (weight > MAX_WEIGHT) return null; // hard rule, no points
            if (weight >= CLASS1_MIN_WEIGHT) return S.lamb_points_class1;
            if (weight >= MIN_WEIGHT) return S.lamb_points_class2;
            return S.lamb_points_below_min;
        }

        function resolveOverride(attrs, weight) {
            var bruising = intOrNull(attrs.bruising);
            if (bruising === 5) return 10; // Condemned
            if (bruising === 3 || bruising === 4 || intOrNull(attrs.fat_color) === 2
                || intOrNull(attrs.muscle) === 3 || (weight !== null && weight < MIN_WEIGHT)) return 7; // Class R
            if (intOrNull(attrs.bruising) === 1 || intOrNull(attrs.muscle) === 2
                || (weight !== null && weight > MAX_WEIGHT)) return 6; // Class 2 (mild bruising, fair muscle, overweight)
            return null;
        }

        function gradeForScore(score, result) {
            GRADE_BANDS.forEach(function (b) {
                if (score >= b.min && score <= b.max) result.candidates.push(b.grade);
            });
            if (!result.candidates.length) {
                result.is_indeterminate = true;
                return 7;
            }
            return result.candidates[0];
        }

        function compute(attrs, weight) {
            var total = 0, missing = [];
            Object.keys(POINTS).forEach(function (field) {
                var val = intOrNull(attrs[field]);
                if (val === null || !(val in POINTS[field])) { missing.push(field); return; }
                total += POINTS[field][val];
            });
            var verdict1 = missing.length ? null : total;
            var hasWeight = !!weight && weight > 0;
            var wPoints = hasWeight ? weightPoints(weight) : null;

            var result = {
                verdict1: verdict1,
                verdict2: (verdict1 !== null && wPoints !== null) ? verdict1 + wPoints : null,
                classification: null, is_indeterminate: false, awaiting_weight: false,
                is_override: false, candidates: [], missing: missing
            };

            var override = resolveOverride(attrs, hasWeight ? weight : null);
            if (override !== null) {
                result.classification = override;
                result.is_override = true;
                return result;
            }
            if (verdict1 === null) return result;

            if (!hasWeight) {
                result.classification = gradeForScore(verdict1 + S.lamb_points_class1, result);
                result.awaiting_weight = true;
                return result;
            }

            result.classification = gradeForScore(result.verdict2, result);
            return result;
        }

        return {
            compute: compute, LABELS: LABELS,
            OVERRIDE_HINT: 'forced by a hard rule (Class R: Severe/Detained bruising, deep yellow fat, poor muscle or under '
                + MIN_WEIGHT + 'kg; Class 2: Mild bruising, fair muscle or over ' + MAX_WEIGHT + 'kg)'
        };
    })();

    var GRADERS = { BG1021: CarcassGrading, BG1900: LambGrading };

    $(document).ready(function () {

        // Report buttons — explicit JS to avoid Bootstrap data-api conflicts
        $('#btn-qa-report').on('click', function () {
            $('#qaGradingReportModal').modal('show');
        });
        $('#btn-slaughter-report').on('click', function () {
            $('#slaughterGradingReportModal').modal('show');
        });

        // Auto-open report modal when navigating from the header dropdown
        var exportParam = new URLSearchParams(window.location.search).get('export');
        if (exportParam === 'qa')        $('#qaGradingReportModal').modal('show');
        if (exportParam === 'slaughter') $('#slaughterGradingReportModal').modal('show');

        var currentGradingRow = null;
        var currentItemCode = null;
        var currentSettlementWeight = null;

        $("#execute-grading-btn").click(function (e) {
            e.preventDefault();
            runGradingClasses();
        });

        $('.params').on("change", function () {
            $('.btn-prevent-multiple-submits').prop('disabled', false);
        });

        // Live grade preview — beef (BG1021) and lamb (BG1900). Recomputes on
        // every attribute change and auto-fills Classification; QA can still
        // pick a different value afterwards before saving.
        function updateAutoGradePreview() {
            var grader = GRADERS[currentItemCode];
            if (!grader) {
                $('#autoGradeHint').text('');
                return;
            }
            var attrCount = currentItemCode === 'BG1900' ? 5 : 6;

            var attrs = {
                dentition: $('#dentition').val(),
                fat_cover: $('#fat_cover').val(),
                fat_color: $('#fat_color').val(),
                meat_color: $('#meat_color').val(),
                bruising: $('#bruising').val(),
                muscle: $('#muscle').val()
            };

            var result = grader.compute(attrs, currentSettlementWeight);

            if (result.classification === null) {
                if (result.verdict1 === null) {
                    $('#autoGradeHint').removeClass('text-warning').addClass('text-muted')
                        .text('Select all ' + attrCount + ' attributes to see the auto-computed grade.');
                    return;
                }

                // Only reachable when verdict1 ties between candidates and
                // settlement weight isn't known yet to break it.
                var tied = result.candidates.map(function (g) { return grader.LABELS[g]; });
                $('#autoGradeHint').removeClass('text-muted').addClass('text-warning')
                    .text('Tied between ' + tied.join(', ') + ' (Verdict 1: ' + result.verdict1 +
                        ') — settlement weight is needed to break the tie.');
                return;
            }

            $('#fat_group').val(result.classification).trigger('change');

            if (result.classification === 10) { // Condemned
                $('#autoGradeHint').removeClass('text-muted').removeClass('text-warning').addClass('text-danger')
                    .text('⚠ Condemned — bruising is marked Condemned. This carcass is recorded as condemned, not graded.');
                return;
            }

            if (result.is_override) {
                $('#autoGradeHint').removeClass('text-muted').removeClass('text-warning').addClass('text-info')
                    .text('Auto-computed: ' + grader.LABELS[result.classification] +
                        ' — ' + grader.OVERRIDE_HINT + ', regardless of the point score.');
                return;
            }

            if (result.awaiting_weight) {
                $('#autoGradeHint').removeClass('text-muted').addClass('text-warning')
                    .text('Suggested: ' + grader.LABELS[result.classification] + ' (Verdict 1: ' + result.verdict1 +
                        ') — provisional; settlement weight is still needed to finalize the grade (weight can only lower it further).');
                return;
            }

            var hint = 'Auto-computed: ' + grader.LABELS[result.classification] +
                ' (Verdict 1: ' + result.verdict1 + ', Verdict 2: ' + result.verdict2 + ')';
            if (result.is_indeterminate) {
                if (result.candidates.length) {
                    var others = result.candidates
                        .filter(function (g) { return g !== result.classification; })
                        .map(function (g) { return grader.LABELS[g]; });
                    hint += '. ⚠ Tied with ' + others.join(', ') + ' — weight did not clearly resolve it; please review.';
                } else {
                    hint += '. ⚠ Weight is outside the expected range — please review.';
                }
                $('#autoGradeHint').removeClass('text-muted').addClass('text-warning');
            } else {
                $('#autoGradeHint').removeClass('text-warning').addClass('text-muted');
            }
            if (currentItemCode === 'BG1021' && currentSettlementWeight > GRADING_SETTINGS.beef_max_weight) {
                hint += '. Heavy carcass (over ' + GRADING_SETTINGS.beef_max_weight +
                    'kg) — graded as the top weight band; please check before saving.';
                $('#autoGradeHint').removeClass('text-muted').addClass('text-warning');
            }
            $('#autoGradeHint').text(hint);
        }

        $('#dentition, #fat_cover, #fat_color, #meat_color, #bruising, #muscle').on('change', updateAutoGradePreview);

        // Condemned asks whether the animal was dead before slaughter (saved as a note with the grade).
        function toggleDeadQuestion() {
            var condemned = $('#fat_group').val() === '10';
            $('#deadBeforeSlaughterGroup').toggle(condemned);
            $('input[name="dead_before_slaughter"]').prop('required', condemned);
            if (!condemned) {
                $('input[name="dead_before_slaughter"]').prop('checked', false);
            }
        }
        $('#fat_group').on('change', toggleDeadQuestion);

        var CAN_REOPEN = @json($canReopen);
        var REOPEN_URL = "{{ url('QA/grading/__ID__/reopen') }}";

        // A locked carcass: approvers and IT may reopen it, everyone else is told whom to ask.
        function reopenThenGrade($td) {
            var aggNo = $td.data('agg_no');
            if (!CAN_REOPEN) {
                toastr.warning('Carcass no. ' + aggNo + ' was locked at ' + $td.data('closes_at') + '. Ask a grading approver to reopen it.', 'Locked');
                return;
            }
            if (!confirm('Carcass no. ' + aggNo + ' was locked at ' + $td.data('closes_at') + '. Reopen it for regrading?')) {
                return;
            }
            $.ajax({
                url: REOPEN_URL.replace('__ID__', $td.data('id')),
                type: 'POST',
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'X-Requested-With': 'XMLHttpRequest' },
                success: function (response) {
                    $td.data('locked', 0).attr('data-locked', '0').data('closes_at', response.closes_at);
                    $td.find('a').attr('class', 'text-success').attr('title', 'Can be changed until ' + response.closes_at)
                        .html('<i class="fas fa-check-circle"></i> graded <i class="fas fa-arrow-right"></i>');
                    addHistoryLine($td.data('id'), 'reopened');
                    toastr.success(response.message, 'Reopened');
                    $td.trigger('click');
                },
                error: function (xhr) {
                    toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not reopen', 'Error');
                }
            });
        }

        function addHistoryLine(id, text) {
            var $cell = $('td.graded-by-cell[data-id="' + id + '"]');
            var now = new Date();
            var pad = function (n) { return (n < 10 ? '0' : '') + n; };
            var stamp = pad(now.getDate()) + '-' + pad(now.getMonth() + 1) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            var $details = $cell.find('details.grading-history').prop('hidden', false);
            $details.find('ul').append($('<li>').text(stamp + ' ' + CURRENT_USER + ': ' + text));
            $details.find('.history-count').text($details.find('li').length);
        }
        var CURRENT_USER = @json(Auth::user()->username ?? '');

        $("body").on("click", ".gradingShow", function (a) {
            a.preventDefault();

            if (String($(this).data('locked')) === '1') {
                reopenThenGrade($(this));
                return;
            }

            currentGradingRow = $(this).closest('tr');

            var id             = $(this).data('id');
            var agg_no         = $(this).data('agg_no');
            var item_code      = $(this).data('item_code');
            var item_name      = $(this).data('item_name');
            var vendor         = $(this).data('vendor');
            var settlement     = $(this).data('settlement_weight');
            // Saved QA values for pre-population
            var savedClass     = $(this).data('classification');
            var savedDentition = $(this).data('dentition');
            var savedFatCover  = $(this).data('fat_cover');
            var savedFatColor  = $(this).data('fat_color');
            var savedMeatColor = $(this).data('meat_color');
            var savedBruising  = $(this).data('bruising');
            var savedMuscle    = $(this).data('muscle');
            var savedNarration = $(this).data('narration');

            $('#item_id').val(id);
            $('#agg_no').val(agg_no);
            $('#item_code').val(item_code);
            $('#item_name').val(item_name);
            $('#vendor_no').val(vendor);
            $('#settlement_weight').val((Math.round(settlement * 100) / 100).toFixed(2));
            $('#narration').val(savedNarration || '');

            // Build fat_group options based on animal type
            $('#fat_group').empty().append('<option disabled selected> select an option </option>');
            if (item_code === 'BG1021') {
                $('#fat_group').append('<option value="1">Premium</option>');
                $('#fat_group').append('<option value="2">High Grade</option>');
                $('#fat_group').append('<option value="8">FAQ</option>');
                $('#fat_group').append('<option value="9">Standard</option>');
                $('#fat_group').append('<option value="3">Commercial</option>');
                $('#fat_group').append('<option value="4">Poor C</option>');
                $('#fat_group').append('<option value="10">Condemned</option>');
            } else {
                $('#fat_group').append('<option value="5">Lamb 1st grade</option>');
                $('#fat_group').append('<option value="6">Lamb 2nd grade</option>');
                $('#fat_group').append('<option value="7">Lamb Class R</option>');
                if (item_code === 'BG1900') {
                    $('#fat_group').append('<option value="10">Condemned</option>');
                }
            }

            // Lamb's scorecard has no dentition, and no Marbling/None fat cover.
            var isLamb = item_code === 'BG1900';
            $('#dentition').closest('.col-md-2').toggle(!isLamb);
            $('#fat_cover option[value="4"], #fat_cover option[value="0"]').prop('disabled', isLamb);
            if (isLamb) {
                savedDentition = '';
            }

            // Re-init select2 on fat_group (dynamic options), then pre-select saved value
            $('#fat_group').select2('destroy').select2();
            if (savedClass !== undefined && savedClass !== '') {
                $('#fat_group').val(savedClass).trigger('change');
            }
            $('#autoGradeHint').text('');
            currentItemCode = item_code;
            currentSettlementWeight = parseFloat(settlement) || null;

            // Pre-populate remaining selects with saved values ('' resets to placeholder)
            // Use !== undefined check so 0 (No Bruises) is correctly restored
            var setSelect = function(id, val) {
                $(id).val((val !== undefined && val !== '') ? val : '').trigger('change');
            };
            setSelect('#dentition',  savedDentition);
            setSelect('#fat_cover',  savedFatCover);
            setSelect('#fat_color',  savedFatColor);
            setSelect('#meat_color', savedMeatColor);
            setSelect('#bruising',   savedBruising);
            setSelect('#muscle',     savedMuscle);

            var savedDead = $(this).data('dead');
            $('input[name="dead_before_slaughter"]').prop('checked', false);
            toggleDeadQuestion();
            if (savedDead !== undefined && savedDead !== '') {
                $('input[name="dead_before_slaughter"][value="' + savedDead + '"]').prop('checked', true);
            }

            $('#gradingShow').modal('show');
        });

        $('#form-grading-slaughter').validate({
            rules: {
                fat_group: { required: true },
                narration:  { maxlength: 50 },
            },
            messages: {
                fat_group: "Please select a classification first",
                narration: { maxlength: "Narration must be at most 50 characters" },
            },
            errorElement: 'span',
            errorPlacement: function (error, element) {
                error.addClass('invalid-feedback');
                element.closest('.form-group').append(error);
            },
            highlight: function (element) {
                $(element).addClass('is-invalid');
            },
            unhighlight: function (element) {
                $(element).removeClass('is-invalid');
            },
            submitHandler: function (form) {
                var $btn = $('.btn-prevent-multiple-submits');
                var originalBtnHtml = $btn.html();
                $btn.prop('disabled', true)
                    .html('<span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span> Saving...');

                var savedRowId    = $('#item_id').val();
                var savedClassText = $('#fat_group option:selected').text().trim();

                $.ajax({
                    url: $(form).attr('action'),
                    type: 'POST',
                    data: $(form).serialize(),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function (response) {
                        // Find the td by data-id (works regardless of DataTable page/order)
                        var $gradingTd = $('td.gradingShow[data-id="' + savedRowId + '"]');
                        $gradingTd.find('a')
                            .attr('class', 'text-success')
                            .html('<i class="fas fa-check-circle"></i> graded <i class="fas fa-arrow-right"></i>');
                        var $classTd = $gradingTd.next('td').text(savedClassText);
                        if (response.dead_before_slaughter === 1) {
                            $classTd.append($('<div class="small font-weight-normal">').text('Dead before slaughter'));
                        }
                        if (!$gradingTd.data('closes_at')) {
                            $gradingTd.data('closes_at', '{{ $editMinutes }} min from now');
                        }
                        $gradingTd.closest('tr').find('.graded-by-name').text(response.graded_by);
                        addHistoryLine(savedRowId, 'graded ' + savedClassText + (response.dead_before_slaughter === 1 ? ' (dead before slaughter)' : ''));

                        // Keep the saved values on the row so reopening it shows them
                        $gradingTd.data({
                            classification: $('#fat_group').val(), dentition: $('#dentition').val(),
                            fat_cover: $('#fat_cover').val(), fat_color: $('#fat_color').val(),
                            meat_color: $('#meat_color').val(), bruising: $('#bruising').val(),
                            muscle: $('#muscle').val(), narration: $('#narration').val(),
                            dead: response.dead_before_slaughter === null || response.dead_before_slaughter === undefined ? '' : response.dead_before_slaughter
                        });

                        // Update the Auto Suggestion cell from what the server just computed
                        var $autoTd = $('td.auto-suggestion-cell[data-id="' + savedRowId + '"]');
                        var waiting = response.waiting_for || [];
                        $gradingTd.closest('tr').toggleClass('qa-row-waiting', waiting.length > 0);
                        if (waiting.length) {
                            $autoTd.html($('<span class="badge badge-waiting">')
                                    .attr('title', 'Still needed: ' + waiting.join(', '))
                                    .text('waiting for ' + waiting.length + ' parameter' + (waiting.length > 1 ? 's' : '')))
                                .append($('<div class="small text-muted">').text(waiting.join(', ')));
                        } else if (response.auto_classification === null || response.auto_classification === undefined) {
                            $autoTd.html('<span class="text-muted">--</span>');
                        } else {
                            var autoHtml = response.auto_classification_label === 'Condemned'
                                ? '<span class="text-danger font-weight-bold">Condemned</span>'
                                : response.auto_classification_label;
                            if (response.awaiting_weight) {
                                autoHtml += ' <span class="badge badge-info" title="Provisional &mdash; settlement weight isn\'t recorded yet; weight can only lower this grade, never raise it">awaiting weight</span>';
                            } else if (response.is_indeterminate) {
                                autoHtml += ' <span class="badge badge-warning" title="Could not be auto-graded with confidence &mdash; please review">flagged</span>';
                            }
                            if (currentItemCode === 'BG1021' && currentSettlementWeight > GRADING_SETTINGS.beef_max_weight) {
                                autoHtml += ' <span class="badge badge-dark" title="Over the heavy limit &mdash; graded as the top weight band; QA can override">heavy</span>';
                            }
                            $autoTd.html(autoHtml);
                        }

                        // Update is_downgraded badge
                        var $downgradedTd = $gradingTd.closest('tr').find('.downgraded-cell');
                        if (response.is_downgraded === null || response.is_downgraded === undefined) {
                            $downgradedTd.html('<span class="badge badge-secondary">--</span>');
                        } else if (response.is_downgraded === 0) {
                            $downgradedTd.html('<span class="badge badge-success">No</span>');
                        } else {
                            $downgradedTd.html('<span class="badge badge-danger">Yes</span>');
                        }

                        updateMetrics($gradingTd.closest('tr'), response.is_downgraded === 1);

                        $('#gradingShow').modal('hide');
                        $btn.prop('disabled', false).html(originalBtnHtml);
                        toastr.success(response.message, 'Saved');
                        setUserMessage('succ', 'err', response.message, '');
                        setTimeout(function () { setUserMessage('succ', 'err', '', ''); }, 3000);
                    },
                    error: function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'An error occurred';
                        toastr.error(msg, 'Error');
                        setUserMessage('succ', 'err', '', msg);
                        $btn.prop('disabled', false).html(originalBtnHtml);
                    }
                });
            }
        });
    });

    // Keep today's metrics bar in step with an AJAX save, without a reload.
    // Only today's rows count; yesterday's rows don't affect today's numbers.
    const updateMetrics = ($row, isDowngraded) => {
        if (!$row.length || $row.attr('data-today') !== '1') {
            return;
        }

        var bump = function (id, delta) {
            var $el = $('#' + id);
            $el.text(Math.max(0, (parseInt($el.text(), 10) || 0) + delta));
        };

        if ($row.attr('data-graded') !== '1') {
            $row.attr('data-graded', '1');
            bump('metric-graded', 1);
            bump('metric-pending', -1);
        }

        var wasDowngraded = $row.attr('data-downgraded') === '1';
        if (wasDowngraded !== isDowngraded) {
            $row.attr('data-downgraded', isDowngraded ? '1' : '0');
            bump('metric-downgraded', isDowngraded ? 1 : -1);
        }

        var total = parseInt($('#metric-total').text(), 10) || 0;
        var pct = total > 0 ? Math.round(parseInt($('#metric-graded').text(), 10) / total * 100) : 0;
        $('#metric-pct').text(pct);
        $('#metric-progress').css('width', pct + '%').attr('aria-valuenow', pct);
    };

    const setUserMessage = (field_succ, field_err, message_succ, message_err) => {
        document.getElementById(field_succ).innerHTML = message_succ;
        document.getElementById(field_err).innerHTML = message_err;
    };

    const runGradingClasses = () => {
        setUserMessage('succ', 'err', 'Generating classifications...', '');
        $.ajax({
            url: "{{ url('QA/run/grading-classes') }}",
            type: 'POST',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (response) {
                setUserMessage('succ', 'err', 'Classifications generated. Reloading...', '');
                setTimeout(function () { window.location.reload(); }, 1000);
            },
            error: function (data) {
                console.log(data.responseJSON);
                setUserMessage('succ', 'err', '', 'Error generating classifications');
            }
        });
    };

</script>
@endsection
