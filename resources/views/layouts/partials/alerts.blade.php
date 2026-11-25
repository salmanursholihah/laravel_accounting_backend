@if (session('success'))
    <div class="alert alert-ok" role="status">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-err" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->has('form'))
    <div class="alert alert-err" role="alert">{{ $errors->first('form') }}</div>
@endif
