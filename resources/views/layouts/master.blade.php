<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="author" content="Ephantus Karanja">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <link rel="shortcut icon" style="" href="{{ asset('assets/img/choice1.png') }}">
    <title>WMS | {{ $title }}</title>

    <!-- Google Font: Source Sans Pro -->
    <link rel="stylesheet"
        href="{{ asset('assets/googlefonts.css') }}">
    <!-- Font Awesome -->
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/fontawesome-free/css/all.min.css') }}">
    <!-- DataTables -->
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <!-- Select2 -->
    <link rel="stylesheet" href="{{ asset('assets/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
    <!-- iCheck -->
    <link rel="stylesheet"
        href="{{ asset('assets/plugins/icheck-bootstrap/icheck-bootstrap.min.css') }}">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('assets/dist/css/adminlte.min.css') }}">
        <!-- axios -->
    <script src="{{ asset('assets/axios.min.js') }}"></script>

    <!-- toastr -->
    <link rel="stylesheet" href="{{ asset('assets/toastr.min.css') }}">

    @yield('styles')
</head>

<body class="hold-transition layout-top-nav">
    <div class="wrapper">

        
        <!-- Navbar -->
        @yield('header')
        <!-- /.navbar -->

        <!-- Content Wrapper. Contains page content -->
        <div class="content-wrapper">
            <!-- Content Header (Page header) -->
            <div class="content-header">
                @yield('content-header')
            </div>
            <!-- /.content-header -->

            <!-- Main content -->
            <div class="content">
                <div class="container-fluid">
                    @yield('content')
                </div><!-- /.container-fluid -->
            </div>
            <!-- /.content -->
        </div>
        <!-- /.content-wrapper -->

        <!-- Main Footer -->
        @include('layouts.footers.footer')
    </div>
    <!-- ./wrapper -->

    <!-- REQUIRED SCRIPTS -->

    <!-- jQuery -->
    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    <!-- Bootstrap 4 -->
    <script src="{{ asset('assets/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <!-- DataTables  & Plugins -->
    <script src="{{ asset('assets/plugins/datatables/jquery.dataTables.min.js') }}"></script>
    <script
        src="{{ asset('assets/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}">
    </script>
    <script
        src="{{ asset('assets/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}">
    </script>
    <script
        src="{{ asset('assets/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}">
    </script>
    <script
        src="{{ asset('assets/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}">
    </script>
    <script
        src="{{ asset('assets/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}">
    </script>
    <script src="{{ asset('assets/plugins/jszip/jszip.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/datatables-buttons/js/buttons.html5.min.js') }}">
    </script>
    <script src="{{ asset('assets/plugins/datatables-buttons/js/buttons.print.min.js') }}">
    </script>
    <script src="{{ asset('assets/plugins/datatables-buttons/js/buttons.colVis.min.js') }}">
    </script>
    <!-- Select2 -->
    <script src="{{ asset('assets/plugins/select2/js/select2.full.min.js') }}"></script>
    <!-- AdminLTE App -->
    <script src="{{ asset('assets/dist/js/adminlte.min.js') }}"></script>

    <!-- toastr -->
    <script src="{{ asset('assets/toastr.min.js') }}"></script>
    {!! Toastr::message() !!}
    @if (isset($errors) && $errors->any())
        <script>toastr.error(@json(e($errors->first())), 'Not saved');</script>
    @endif

    <!-- jQuery Validation -->
    <script src="{{ asset('assets/plugins/jquery-validation/jquery.validate.min.js') }}"></script>

    <script>
         $(document).ready(function () {
            $('.form-prevent-multiple-submits').on('submit', function(){
                $(".btn-prevent-multiple-submits").attr('disabled', true);
            });
        });


        // The PDF library is over 2 MB, so it is fetched the first time someone clicks PDF.
        let pdfLibrary = null;
        function loadPdfLibrary() {
            return pdfLibrary ??= $.getScript("{{ asset('assets/plugins/pdfmake/pdfmake.min.js') }}")
                .then(() => $.getScript("{{ asset('assets/plugins/pdfmake/vfs_fonts.js') }}"))
                .fail(() => { pdfLibrary = null; toastr.error('Could not load the PDF tool. Try again.'); });
        }
        const pdfHtml5 = $.fn.dataTable.ext.buttons.pdfHtml5;
        $.fn.dataTable.ext.buttons.pdfOnDemand = $.extend({}, pdfHtml5, {
            available: () => true,
            action: function (...args) {
                loadPdfLibrary().then(() => pdfHtml5.action.apply(this, args));
            }
        });

        $(function () {
            const exportOptions = { columns: ':not(.no-export)' };
            const lengths = { example1: [5, 10, 25, 50], example2: [5, 10, 25, 50], example3: [3, 5, 10, 25, 50], farmersView: [10, 15, 25, 50] };

            $.each(lengths, function (id, sizes) {
                if (!document.getElementById(id)) {
                    return;
                }
                $('#' + id).DataTable({
                    columnDefs: [{ orderable: false, targets: 'no-sort' }],
                    responsive: false,
                    autoWidth: false,
                    lengthChange: true,
                    deferRender: true,
                    order: [],
                    lengthMenu: [[...sizes, -1], [...sizes, 'All']],
                    buttons: [
                        { extend: 'excelHtml5', exportOptions },
                        { extend: 'pdfOnDemand', exportOptions },
                        { extend: 'csvHtml5', exportOptions },
                        'colvis'
                    ],
                }).buttons().container().appendTo('#' + id + '_wrapper .col-md-6:eq(0)');
            });
        });

        $(function () {
            //Initialize Select2 Elements
            $('.select2').select2()
        });


    </script>

    <!-- @if (app()->environment('production'))
        @include('prevent-inspection')
    @endif -->
    
    @yield('scripts')

</body>

</html>
