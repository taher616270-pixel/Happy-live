<?php

use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\TaskReceived;
use Laravel\Octane\Events\TaskTerminated;
use Laravel\Octane\Events\TickReceived;
use Laravel\Octane\Events\TickTerminated;
use Laravel\Octane\Events\WorkerErrorOccurred;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\Events\WorkerStopping;
use Laravel\Octane\Listeners\CloseMonologHandlers;
use Laravel\Octane\Listeners\EnsureUploadedFilesAreValid;
use Laravel\Octane\Listeners\EnsureUploadedFilesCanBeMoved;
use Laravel\Octane\Listeners\FlushOnce;
use Laravel\Octane\Listeners\FlushTemporaryContainerInstances;
use Laravel\Octane\Listeners\ReportException;
use Laravel\Octane\Listeners\StopWorkerIfNecessary;
use Laravel\Octane\Octane;
use App\Listeners\CaptureTransactionBaselineBeforeOctaneRequest;
use App\Listeners\CloseLeakedTransactionsAfterOctaneRequest;
use App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest;
use App\Support\I18n\RefreshTranslatorOnNewVersion;

return [

    /*
    |--------------------------------------------------------------------------
    | Octane Server
    |--------------------------------------------------------------------------
    |
    | This value is the type of server that Octane will be running on.
    |
    */

    'server' => env('OCTANE_SERVER', 'swoole'),

    /*
    |--------------------------------------------------------------------------
    | Octane Port
    |--------------------------------------------------------------------------
    |
    | This value is the port that Octane will be listening on.
    |
    */

    'port' => env('OCTANE_PORT', 8000),

    /*
    |--------------------------------------------------------------------------
    | Octane Workers
    |--------------------------------------------------------------------------
    |
    | The number of workers that should be assigned to Octane. By default,
    | this will be the number of CPU cores available on the machine.
    |
    */

    'workers' => env('OCTANE_WORKERS'),

    /*
    |--------------------------------------------------------------------------
    | Octane Task Workers
    |--------------------------------------------------------------------------
    |
    | From docker/octane.php (task_worker_num). The image sets OCTANE_TASK_WORKERS=4
    | and the old override read it, but this file never did, so after the merge the
    | task workers would have fallen back to "auto" (one per CPU).
    |
    */

    'task_workers' => env('OCTANE_TASK_WORKERS', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Octane Max Requests
    |--------------------------------------------------------------------------
    |
    | The number of requests an Octane worker will process before being
    | recycled. This is useful for preventing memory leaks.
    |
    */

    'max_requests' => env('OCTANE_MAX_REQUESTS', 500),

    /*
    |--------------------------------------------------------------------------
    | Octane Tick Frequency
    |--------------------------------------------------------------------------
    |
    | The number of milliseconds between each "tick" of the Octane server.
    |
    */

    'tick_frequency' => env('OCTANE_TICK_FREQUENCY', 1000),

    /*
    |--------------------------------------------------------------------------
    | Octane Cache Table Size
    |--------------------------------------------------------------------------
    |
    | The size of the Swoole table used for caching.
    |
    */

    'cache_table_size' => env('OCTANE_CACHE_TABLE_SIZE', 32000),

    /*
    |--------------------------------------------------------------------------
    | Octane Listeners
    |--------------------------------------------------------------------------
    |
    | All of the event listeners for Octane's events are defined below. These
    | listeners are responsible for resetting your application's state for
    | the next request. You may even add your own listeners to the list.
    |
    | NOTE: This MUST stay the FULL default Octane listener list. mergeConfigFrom
    | does a shallow array_merge on the top-level `octane` key, so defining the
    | `listeners` key here REPLACES the package default wholesale — it is not
    | deep-merged. A previous partial list (RequestTerminated only) silently
    | dropped FlushLogContext (and every other per-request reset listener),
    | which leaked the request_id (Log::withContext) from the RequestId
    | middleware across requests on the same Swoole worker — corrupting the
    | correlation id. We therefore copy the package default in full and only
    | ADD our DisconnectIdleDbConnections under RequestTerminated.
    |
    */

    'listeners' => [
        WorkerStarting::class => [
            EnsureUploadedFilesAreValid::class,
            EnsureUploadedFilesCanBeMoved::class,
        ],

        RequestReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            ...Octane::prepareApplicationForNextRequest(),
            // snapshot each connection's
            // transaction level before this request runs, so
            // CloseLeakedTransactionsAfterOctaneRequest only closes what THIS
            // request leaked.
            CaptureTransactionBaselineBeforeOctaneRequest::class,
            // laravel-admin's page assets are
            // public statics that outlive the request; put them back to the
            // post-boot state before app/Admin/bootstrap.php re-adds the panel's.
            ResetLaravelAdminStateBeforeOctaneRequest::class,
            // I18N-2: a translation edited since this worker loaded its lines becomes visible on the next request.
            RefreshTranslatorOnNewVersion::class,
        ],

        RequestHandled::class => [
            //
        ],

        RequestTerminated::class => [
            // FlushUploadedFiles::class,

            // must run BEFORE
            // DisconnectIdleDbConnections below - disconnecting a connection
            // resets its transaction level to 0 on the next resolve(), which
            // would hide a leaked transaction instead of rolling it back and
            // logging it.
            CloseLeakedTransactionsAfterOctaneRequest::class,

            // App addition: disconnect idle DB connections after each request to
            // prevent connection leaks under Octane/Swoole long-lived workers.
            \App\Listeners\DisconnectIdleDbConnections::class,
        ],

        TaskReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            //
        ],

        TaskTerminated::class => [
            //
        ],

        TickReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            //
        ],

        TickTerminated::class => [
            //
        ],

        OperationTerminated::class => [
            FlushOnce::class,
            FlushTemporaryContainerInstances::class,
            // DisconnectFromDatabases::class,
            // CollectGarbage::class,
        ],

        WorkerErrorOccurred::class => [
            ReportException::class,
            StopWorkerIfNecessary::class,
        ],

        WorkerStopping::class => [
            CloseMonologHandlers::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Octane Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware are applied to all requests processed by Octane.
    |
    */

    'middleware' => [
        // 'Illuminate\Http\Middleware\TrustProxies',
    ],

    /*
    |--------------------------------------------------------------------------
    | Octane Warm
    |--------------------------------------------------------------------------
    |
    | These classes will be instantiated and registered in the container
    | when Octane starts. This is useful for warming up the application.
    |
    */

    'warm' => [
        // From docker/octane.php: the package's own default list. An empty array here replaced it (the key is
        // not deep-merged), so an install running this file as it stood would have warmed nothing. Warming only
        // pre-resolves services at worker start; it changes no request behaviour.
        ...Octane::defaultServicesToWarm(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Octane Flush
    |--------------------------------------------------------------------------
    |
    | From docker/octane.php. These bindings are dropped before every request so an
    | auth / session / request object built for one visitor can never be served to
    | the next one on the same Swoole worker.
    |
    */

    'flush' => [
        'auth',
        'auth.driver',
        'session',
        'session.store',
        'request',
    ],

    /*
    |--------------------------------------------------------------------------
    | Garbage Collection
    |--------------------------------------------------------------------------
    |
    | From docker/octane.php: same default as the package (50 MB), now tunable per deployment from .env.
    |
    */

    'garbage' => (int) env('OCTANE_GARBAGE_COLLECTION', 50),

    /*
    |--------------------------------------------------------------------------
    | Swoole Options
    |--------------------------------------------------------------------------
    |
    | Configure Swoole-specific server options here. The log_level is set
    | to ERROR (5) to suppress harmless "Unsupported SSL request" warnings
    | that occur when clients attempt HTTPS on the plain HTTP port.
    |
    | Log Levels: 0=DEBUG, 1=TRACE, 2=INFO, 3=NOTICE, 4=WARNING, 5=ERROR
    |
    */

    'swoole' => [
        'options' => [
            'log_level' => env('SWOOLE_LOG_LEVEL', 0),
            'log_file' => env('SWOOLE_LOG_FILE', '/dev/stderr'),

            // From docker/octane.php. The package forces enable_coroutine to false; it stays true. It is load-bearing: FixedRecoveryResponseTime
            // (the 150 ms floor on password recovery) waits with Swoole\Coroutine::sleep() when it runs inside a
            // coroutine, which yields the worker; with false it would fall back to usleep() and park the whole
            // worker for 150 ms on every recovery request. Pinned by OctaneConfigIsWhatShipsTest.
            'enable_coroutine' => true,

            // From docker/octane.php: TCP_NODELAY stops Nagle from delaying small
            // responses (the JSON API), and SO_REUSEPORT lets every reactor accept on the same port instead of
            // contending on one accept lock.
            'open_tcp_nodelay' => true,
            'enable_reuse_port' => true,

            // Hard ceiling on a single request body. Swoole buffers the whole
            // body into worker memory (rawContent) BEFORE any controller runs,
            // so an application-level size check cannot protect the worker — a
            // giant PUT to media/local would OOM it first. This rejects an
            // oversize packet at the server edge. 300 MB leaves headroom above
            // LocalUploadController::MAX_BYTES (256 MB) for headers/framing.
            'package_max_length' => (int) env('SWOOLE_PACKAGE_MAX_LENGTH', 300 * 1024 * 1024),

            // A signed-in panel page is one whole document of 0.8-1.5 MB
            // (menu, grid, inline scripts; see DisablePjaxForOctane) and
            // grows with every feature's pages. Swoole's send buffers
            // default to 2 MB: a document past that is cut off at the
            // origin, Cloudflare reports the host as erroring, and the
            // panel answers 502 while the small login page and the JSON
            // API keep answering 200 -- exactly the split seen live on
            // /admin/agencies. Give the send side room for the document
            // the panel actually renders.
            'buffer_output_size' => (int) env('SWOOLE_OUTPUT_BUFFER_SIZE', 32 * 1024 * 1024),
            'package_output_buffer_size' => (int) env('SWOOLE_OUTPUT_BUFFER_SIZE', 32 * 1024 * 1024),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploaded media
    |--------------------------------------------------------------------------
    |
    | public/storage is served by Swoole on the panel's own domain, with a
    | Content-Type taken from the file extension. Should active content ever get
    | stored there (an .svg with script, an .html), these headers keep it from
    | running in the panel's origin: nosniff stops type guessing, and the CSP
    | sandbox gives any document opened from storage an opaque origin with
    | scripts off. Media loaded by <img>/<video>/fetch is unaffected.
    |
    */

    'static_file_headers' => [
        'storage/*' => [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'",
        ],
    ],

];
