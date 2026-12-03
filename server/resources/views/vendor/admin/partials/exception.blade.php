@if($errors->hasBag('exception'))
    @php
        // Encore swallows grid exceptions into a MessageBag without reporting
        // them, which made production failures undiagnosable from the logs.
        $__exceptionBag = $errors->getBag('exception');
        \Log::error('Admin panel exception (Encore grid/form)', [
            'type' => $__exceptionBag->first('type'),
            'message' => $__exceptionBag->first('message'),
            'file' => $__exceptionBag->first('file'),
            'line' => $__exceptionBag->first('line'),
            'url' => request()->fullUrl(),
            'admin_user' => optional(\Encore\Admin\Facades\Admin::user())->id,
            'trace' => \Illuminate\Support\Str::limit((string) $__exceptionBag->first('trace'), 4000),
        ]);
    @endphp
    @if(config('app.debug') == true)
        <?php $error = $errors->getBag('exception');?>
        <div class="alert alert-warning alert-dismissable">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
            <h4>
                <i class="icon fa fa-warning"></i>
                <i class="pnl-dotted" title="{{ $error->first('type') }}" ondblclick="var f=this.innerHTML;this.innerHTML=this.title;this.title=f;">{{ class_basename($error->first('type')) }}</i>
                {{ __('In') }} <i class="pnl-dotted" title="{{ $error->first('file') }} {{ __('line') }} {{ $error->first('line') }}" ondblclick="var f=this.innerHTML;this.innerHTML=this.title;this.title=f;">{{ basename($error->first('file')) }} {{ __('line') }} {{ $error->first('line') }}</i> :
            </h4>
            <p><a class="pnl-pointer" onclick="$('#laravel-admin-exception-trace').toggleClass('hidden');$('i', this).toggleClass('fa-angle-double-down fa-angle-double-up');"><i class="fa fa-angle-double-down"></i>&nbsp;&nbsp;{{ $error->first('message') }}</a></p>

            <p class="hidden" id="laravel-admin-exception-trace"><br>{!! nl2br(e($error->first('trace'))) !!}</p>
        </div>
    @else
        <div class="alert alert-warning">
            <h4><i class="icon fa fa-warning"></i> {{ __('An error occurred while loading this page.') }}</h4>
            <p>{{ __('Please check the application logs or contact the administrator.') }}</p>
        </div>
    @endif
@endif