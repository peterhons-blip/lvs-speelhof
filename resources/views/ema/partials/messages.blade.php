<link rel="stylesheet" href="{{ asset('css/ema.css') }}?v=2">
@if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="library-errors" role="alert"><strong>Controleer de volgende gegevens:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
