<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">

        <link rel="icon" type="image/gif" href="{{asset('assets/icon/education.png')}}" />
        <title>@if(isset($default['page_name'])){{ $default['page_name'] }}@endif</title>
        <!-- Tell the browser to be responsive to screen width -->
        <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
        <!-- Bootstrap 3.3.7 -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/bootstrap/dist/css/bootstrap.min.css')}}">
        <!-- Font Awesome -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/font-awesome/css/font-awesome.min.css')}}">
        @php
          // Halaman kasir (Tambah Transaksi biasa & HP) hanya memuat aset yang dipakai,
          // agar tetap cepat saat internet toko lambat. Halaman lain tidak berubah.
          $slimKasir = isset($default['page'], $default['section'])
                    && $default['page'] == 'transaction'
                    && in_array($default['section'], ['create', 'create-mobile']);
        @endphp
        @if($slimKasir)
        <link rel="stylesheet" href="{{asset('assets/dist/css/AdminLTE.min.css')}}">
        @else
        <!-- Ionicons -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/Ionicons/css/ionicons.min.css')}}">
        <!-- Theme style -->
        <link rel="stylesheet" href="{{asset('assets/dist/css/AdminLTE.min.css')}}">
        <!-- AdminLTE Skins. Choose a skin from the css/skins
           folder instead of downloading all of them to reduce the load. -->
        <link rel="stylesheet" href="{{asset('assets/plugins/iCheck/all.css')}}">
        <link rel="stylesheet" href="{{asset('assets/dist/css/skins/_all-skins.min.css')}}">
        <!-- Morris chart -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/morris.js/morris.css')}}">
        <!-- jvectormap -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/jvectormap/jquery-jvectormap.css')}}">
        <!-- Date Picker -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/bootstrap-datepicker/dist/css/bootstrap-datepicker.min.css')}}">
        <!-- Daterange picker -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/bootstrap-daterangepicker/daterangepicker.css')}}">
        <!-- Select2 -->
        <link rel="stylesheet" href="{{asset('assets/bower_components/select2/dist/css/select2.min.css')}}">
        <!-- bootstrap wysihtml5 - text editor -->
        <link rel="stylesheet" href="{{asset('assets/plugins/bootstrap-wysihtml5/bootstrap3-wysihtml5.min.css')}}">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cookie&family=Cormorant&family=Dosis&family=Noto+Sans+Arabic&family=Crimson+Text&family=Dancing+Script&family=Inter:wght@300;400;500;600">
        @endif
        <meta name="csrf-token" content="{{ csrf_token() }}">
    </head>

    <style type="text/css">
      body, span, h1, h2, h3
      {
        font-family: inter, -apple-system, "Segoe UI", Roboto, Arial, sans-serif !important;
        font-weight: 300;
        color: black;
/*        color: #FF7B54;*/
      }

      .box 
      {
        border: none;
      }

      .box-title, th
      {
        font-weight: 500;
      }

      label
      {
        font-weight: 400;
      }

      .content-wrapper 
      {
        background-color: "{{ config('app.app_color') }}";
      }

      .no-btn
      {
          border: 0;
          background-color: transparent;
          color: #FF7B54;
      }

      .btn
      {
        border-color: #FF7B54; 
        background-color: white; 
        color: black;
      }

      .btn:hover
      {
        background-color: #FF7B54; 
        color: white;
      }

      td .fa
      {
        color: #FF7B54;
      }

      #myBtn {
        display: none;
        position: fixed;
        bottom: 20px;
        right: 30px;
        z-index: 99;
        font-size: 18px;
        border: none;
        outline: none;
        background-color: red;
        color: white;
        cursor: pointer;
        padding: 15px;
        border-radius: 4px;
      }

      #myBtn:hover {
        background-color: #555;
      }
    </style>

    <body class="hold-transition sidebar-mini @if(isset($default['section'])) @if($default['section'] == 'create-touch' || ($default['page'] == 'good-loading' && $default['section'] == 'create') || ($default['page'] == 'internal-transaction' && $default['section'] == 'create')) sidebar-collapse @endif @endif" style="background-color: {{ \Auth::user()->color }} !important" id="my-body">
        <div class="wrapper">

            <div onclick="topFunction()" id="myBtn" title="Go to top"><i class="fa fa-arrow-circle-up fa-lg" style="color: white;" aria-hidden="true"></i></div>

            <!-- <div style="position: fixed; width: 100%;"> -->
              <div>
              <header class="main-header" style="background-color: white !important;border-bottom: 0.5px; border: solid #DDDDDD;width: 100%;">
                  <a href="{{ url('/admin/' ) }}" class="logo">
                  <span class="logo-mini"><img src="{{asset('assets/icon/education.png')}}" class="user-image" alt="User Image" style="width: 80%"></span>
                  <span class="logo-lg" style="font-family: dosis !important;"><img src="{{asset('assets/icon/education.png')}}" class="user-image" alt="User Image" style="width: 15%;"> {{ config('app.name') }}</span>
                </a>
                
                <nav class="navbar navbar-static-top" style="background-color: #FFFFFF !important">
                  <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button">
                    <span class="sr-only">Toggle navigation</span>
                  </a>

                  <div class="navbar-custom-menu">
                    <ul class="nav navbar-nav">
                      {{-- Toko aktif (multi-toko). Admin semua toko bisa berpindah; akun lain hanya melihat tokonya. --}}
                      <li class="toko-aktif">
                        @if(\App\Services\TokoAktif::bisaPilih())
                          <form method="POST" action="{{ route('admin.toko-aktif') }}" style="padding: 10px 12px 0;">
                            {{ csrf_field() }}
                            <i class="fa fa-building" aria-hidden="true" style="color:#3c8dbc"></i>
                            <select name="store_id" onchange="this.form.submit()" title="Ganti toko" aria-label="Toko aktif"
                                    style="border:1px solid #3c8dbc;border-radius:4px;padding:4px 6px;font-weight:bold;color:#3c8dbc;background:#fff;">
                              @foreach(\App\Models\Store::aktif() as $toko)
                                <option value="{{ $toko->id }}" @if($toko->id === tokoAktif()) selected @endif>{{ $toko->name }}</option>
                              @endforeach
                            </select>
                          </form>
                        @else
                          <a style="font-weight:bold;color:#3c8dbc;cursor:default;"><i class="fa fa-building" aria-hidden="true"></i> {{ \App\Services\TokoAktif::nama() }}</a>
                        @endif
                      </li>
                      <li class="dropdown user user-menu">
                          <a href="{{ url('/profile') }}">
                          <img src="{{asset('assets/icon/programmer.png')}}" class="user-image" alt="User Image">
                          <span class="hidden-xs">{{ \Auth::user()->name }} | {{ $role }} </span>
                        </a>
                      </li>
                      <li class="dropdown user user-menu">
                        <a href=@if($role != 'admin') "{{ url('/' . $role . '/logout') }}" @else "{{ url('/logout') }}" @endif onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i class="fa fa-power-off" aria-hidden="true" style="color: red"></i></a>

                        <form id="logout-form" action="{{ url('/' . $role . '/logout') }}" method="POST" style="display: none;">
                            {{ csrf_field() }}
                        </form>
                      </li>
                    </ul>
                  </div>
                </nav>
              </header>

              @include('layout.sidebar')

              @if($errors->has('periode'))
                {{-- closed period (tutup buku), also for pages without their own error box --}}
                <div class="alert alert-danger alert-dismissible" style="position:fixed; top:60px; right:16px; left:16px; z-index:2000; max-width:640px; margin-left:auto; font-size:15px;">
                  <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                  <i class="icon fa fa-lock"></i> {{ $errors->first('periode') }}
                </div>
              @endif

              <!-- <div style="position: fixed; overflow-y: scroll; top:8%; bottom: 0; width: 100%;"> -->
                @yield('content')
              <!-- </div> -->

              <footer class="main-footer">
                  <div class="pull-right hidden-xs">
                    <b>Copyright &copy; 2022 #jadi_aplikasi by NTN Group</b>
                  </div>
                  <strong>Template by <a href="https://adminlte.io">Almsaeed Studio</a>.</strong> 
              </footer>
            </div>
        </div>
    </body>

    <script src="{{asset('assets/bower_components/jquery/dist/jquery.min.js')}}"></script>
    @if($slimKasir)
    <script src="{{asset('assets/bower_components/bootstrap/dist/js/bootstrap.min.js')}}"></script>
    <script src="{{asset('assets/bower_components/jquery-slimscroll/jquery.slimscroll.min.js')}}"></script>
    <script src="{{asset('assets/dist/js/adminlte.min.js')}}"></script>
    {{-- instascan (1,5 MB) dimuat oleh halaman kasir hanya saat kamera dipakai --}}
    @else
    <!-- jQuery UI 1.11.4 -->
    <script src="{{asset('assets/bower_components/jquery-ui/jquery-ui.min.js')}}"></script>
    <!-- Resolve conflict in jQuery UI tooltip with Bootstrap tooltip -->
    <script>
      $.widget.bridge('uibutton', $.ui.button);
    </script>
    <!-- Bootstrap 3.3.7 -->
    <script src="{{asset('assets/bower_components/bootstrap/dist/js/bootstrap.min.js')}}"></script>
    <!-- Select2 -->
    <script src="{{asset('assets/bower_components/select2/dist/js/select2.full.min.js')}}"></script>
    <!-- Morris.js charts -->
    <script src="{{asset('assets/bower_components/raphael/raphael.min.js')}}"></script>
    <script src="{{asset('assets/bower_components/morris.js/morris.min.js')}}"></script>
    <!-- ChartJS -->
    <script src="{{asset('assets/bower_components/chart.js/Chart.js')}}"></script>
    <!-- Sparkline -->
    <script src="{{asset('assets/bower_components/jquery-sparkline/dist/jquery.sparkline.min.js')}}"></script>
    <!-- jvectormap -->
    <script src="{{asset('assets/plugins/jvectormap/jquery-jvectormap-1.2.2.min.js')}}"></script>
    <script src="{{asset('assets/plugins/jvectormap/jquery-jvectormap-world-mill-en.js')}}"></script>
    <!-- jQuery Knob Chart -->
    <script src="{{asset('assets/bower_components/jquery-knob/dist/jquery.knob.min.js')}}"></script>
    <!-- daterangepicker -->
    <script src="{{asset('assets/bower_components/moment/min/moment.min.js')}}"></script>
    <script src="{{asset('assets/bower_components/bootstrap-daterangepicker/daterangepicker.js')}}"></script>
    <!-- datepicker -->
    <script src="{{asset('assets/bower_components/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js')}}"></script>
    <!-- Bootstrap WYSIHTML5 -->
    <script src="{{asset('assets/plugins/bootstrap-wysihtml5/bootstrap3-wysihtml5.all.min.js')}}"></script>
    <!-- Slimscroll -->
    <script src="{{asset('assets/bower_components/jquery-slimscroll/jquery.slimscroll.min.js')}}"></script>
    <!-- FastClick -->
    <script src="{{asset('assets/bower_components/fastclick/lib/fastclick.js')}}"></script>
    <!-- AdminLTE App -->
    <script src="{{asset('assets/dist/js/adminlte.min.js')}}"></script>
    <!-- AdminLTE dashboard demo (This is only for demo purposes) -->
    <script src="{{asset('assets/dist/js/pages/dashboard.js')}}"></script>
    <!-- AdminLTE for demo purposes -->
    <script src="{{asset('assets/dist/js/demo.js')}}"></script>
    <script src="{{asset('assets/instascan.min.js')}}"></script>
    @endif

    <script type="text/javascript">
      let mybutton = document.getElementById("myBtn");

      // When the user scrolls down 20px from the top of the document, show the button
      window.onscroll = function() {scrollFunction()};

      function scrollFunction() {
        if (document.body.scrollTop > 20 || document.documentElement.scrollTop > 20) {
          mybutton.style.display = "block";
        } else {
          mybutton.style.display = "none";
        }
      }

      // When the user clicks on the button, scroll to the top of the document
      function topFunction() {
        document.body.scrollTop = 0;
        document.documentElement.scrollTop = 0;
      }
    </script>

    @yield('js-addon')
</html>