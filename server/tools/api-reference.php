<?php

/**
 * Generates docs/API.md from the routes the application actually registers.
 *
 *     php tools/api-reference.php [--out=docs/API.md] [--prefix=api]
 *
 * Nothing here is a hand-written list of endpoints: it boots the framework,
 * walks the route collection, and reads each handler's source with a real PHP
 * parser. Rename a controller or add a validation rule and the next run says
 * so. A reference typed by hand starts lying the week after it ships.
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Routing\Route as IlluminateRoute;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard as PrettyPrinter;

$base = dirname(__DIR__);

require $base.'/vendor/autoload.php';

$app = require $base.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m)) {
        $options[$m[1]] = $m[2];
    }
}

$prefix = trim($options['prefix'] ?? 'api', '/');
$outPath = $base.'/'.ltrim($options['out'] ?? 'docs/API.md', '/');

/* ------------------------------------------------------------------ */
/* Source reading                                                     */
/* ------------------------------------------------------------------ */

final class SourceIndex
{
    private array $asts = [];

    private $parser;

    private NodeFinder $finder;

    private PrettyPrinter $printer;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForHostVersion();
        $this->finder = new NodeFinder();
        $this->printer = new PrettyPrinter();
    }

    /** @return Node\Stmt[] */
    public function ast(string $file): array
    {
        if (! array_key_exists($file, $this->asts)) {
            $this->asts[$file] = [];
            if (is_file($file)) {
                try {
                    $this->asts[$file] = $this->parser->parse(file_get_contents($file)) ?? [];
                } catch (Throwable) {
                    $this->asts[$file] = [];
                }
            }
        }

        return $this->asts[$file];
    }

    public function closure(string $file, int $line): ?Node\Expr
    {
        foreach ([Node\Expr\Closure::class, Node\Expr\ArrowFunction::class] as $class) {
            foreach ($this->finder->findInstanceOf($this->ast($file), $class) as $node) {
                if ($node->getStartLine() === $line) {
                    return $node;
                }
            }
        }

        return null;
    }

    public function method(string $file, string $name, ?int $line = null): ?Node\Stmt\ClassMethod
    {
        $fallback = null;
        foreach ($this->finder->findInstanceOf($this->ast($file), Node\Stmt\ClassMethod::class) as $m) {
            if ($m->name->toString() !== $name) {
                continue;
            }
            if ($line !== null && $m->getStartLine() === $line) {
                return $m;
            }
            $fallback ??= $m;
        }

        return $fallback;
    }

    /** @return Node[] */
    public function find(array|Node $nodes, string $class): array
    {
        return $this->finder->findInstanceOf($nodes, $class);
    }

    public function print(Node\Expr $node): string
    {
        return trim(preg_replace('/\s+/', ' ', $this->printer->prettyPrintExpr($node)));
    }
}

$src = new SourceIndex();

/** A rule value as a developer would write it: `required|string|max:20`. */
$ruleText = function (Node\Expr $value) use ($src): string {
    if ($value instanceof Node\Scalar\String_) {
        return trim($value->value);
    }
    if ($value instanceof Node\Expr\Array_) {
        $parts = [];
        foreach ($value->items as $sub) {
            if ($sub instanceof Node\ArrayItem) {
                $parts[] = $sub->value instanceof Node\Scalar\String_
                    ? trim($sub->value->value)
                    : $src->print($sub->value);
            }
        }

        return implode('|', $parts);
    }

    return $src->print($value);
};

/**
 * Pull `'field' => rules` pairs out of one array literal. A nested array is
 * treated as that field's rule list, not as a separate rule set.
 */
$readRuleArray = function (Node\Expr\Array_ $array) use ($ruleText): array {
    $rules = [];
    foreach ($array->items as $item) {
        if (! $item instanceof Node\ArrayItem || ! $item->key instanceof Node\Scalar\String_) {
            continue;
        }
        $text = trim($ruleText($item->value));
        if ($text !== '') {
            $rules[$item->key->value] = $text;
        }
    }

    return $rules;
};

/** Array literals in a scope that are a rule set: returned, or assigned to a local. */
$candidateRuleArrays = function (Node $scope) use ($src): array {
    $found = [];
    foreach ($src->find($scope, Node\Stmt\Return_::class) as $return) {
        $expr = $return->expr;
        if ($expr instanceof Node\Expr\Array_) {
            $found[] = $expr;
        } elseif ($expr instanceof Node\Expr\FuncCall
            && $expr->name instanceof Node\Name
            && $expr->name->toLowerString() === 'array_merge') {
            foreach ($expr->args as $arg) {
                if ($arg instanceof Node\Arg && $arg->value instanceof Node\Expr\Array_) {
                    $found[] = $arg->value;
                }
            }
        }
    }
    foreach ($src->find($scope, Node\Expr\Assign::class) as $assign) {
        if ($assign->var instanceof Node\Expr\Variable && $assign->expr instanceof Node\Expr\Array_) {
            $found[] = $assign->expr;
        }
    }

    return $found;
};

/** Rules declared by a FormRequest subclass. */
$formRequestRules = function (string $class) use ($src, $readRuleArray, $candidateRuleArrays, $ruleText): array {
    try {
        $ref = new ReflectionClass($class);
        if (! $ref->hasMethod('rules')) {
            return [];
        }
        $method = $ref->getMethod('rules');
        $file = (string) $method->getFileName();
        $node = $src->method($file, 'rules', $method->getStartLine());
    } catch (Throwable) {
        return [];
    }
    if ($node === null) {
        return [];
    }

    $rules = [];
    foreach ($candidateRuleArrays($node) as $array) {
        $rules += $readRuleArray($array);
    }

    // Conditional additions: `$rules['field'] = ...`
    foreach ($src->find($node, Node\Expr\Assign::class) as $assign) {
        if ($assign->var instanceof Node\Expr\ArrayDimFetch && $assign->var->dim instanceof Node\Scalar\String_) {
            $key = $assign->var->dim->value;
            $text = trim($ruleText($assign->expr));
            if ($text !== '' && ! isset($rules[$key])) {
                $rules[$key] = $text;
            }
        }
    }

    return ['rules' => $rules, 'conditional' => branches($src, $node)];
};

/** Does this scope choose between rule sets at runtime? */
function branches(SourceIndex $src, Node $scope): bool
{
    foreach ([Node\Stmt\If_::class, Node\Stmt\Switch_::class, Node\Expr\Match_::class, Node\Expr\Ternary::class] as $class) {
        if ($src->find($scope, $class) !== []) {
            return true;
        }
    }

    return false;
}

/** Rules validated inline in a handler body: ->validate([...]) / Validator::make($x, [...]). */
$inlineRules = function (Node $scope) use ($src, $readRuleArray): array {
    $rules = [];
    $sets = 0;
    foreach ($src->find($scope, Node\Expr\MethodCall::class) as $call) {
        if (! $call->name instanceof Node\Identifier || $call->name->toString() !== 'validate') {
            continue;
        }
        foreach ($call->args as $arg) {
            if ($arg instanceof Node\Arg && $arg->value instanceof Node\Expr\Array_) {
                $rules += $readRuleArray($arg->value);
                $sets++;
                break;
            }
        }
    }
    foreach ($src->find($scope, Node\Expr\StaticCall::class) as $call) {
        if (! $call->name instanceof Node\Identifier
            || ! in_array($call->name->toString(), ['make', 'validate'], true)
            || ! $call->class instanceof Node\Name
            || ! str_contains($call->class->toLowerString(), 'validator')) {
            continue;
        }
        foreach (array_slice($call->args, 1) as $arg) {
            if ($arg instanceof Node\Arg && $arg->value instanceof Node\Expr\Array_) {
                $rules += $readRuleArray($arg->value);
                $sets++;
                break;
            }
        }
    }

    return ['rules' => $rules, 'conditional' => $sets > 1];
};

/* ------------------------------------------------------------------ */
/* Authentication classification                                      */
/* ------------------------------------------------------------------ */

/**
 * Read the middleware stack, not the endpoint name. Every entry here is the
 * one question a developer asks first: can I call this without a token?
 */
$classifyAuth = function (array $middleware): array {
    $has = function (string $needle) use ($middleware): bool {
        foreach ($middleware as $m) {
            if (stripos($m, $needle) !== false) {
                return true;
            }
        }

        return false;
    };

    $isAdmin = $has('AdminIpMiddleware') || preg_grep('/^admin$/', $middleware);

    if ($has('AuthenticateAdminOrSanctum')) {
        return ['admin+bearer', 'Admin panel session **or** `Authorization: Bearer`'];
    }
    if ($has('Authenticate:sanctum') || $has('auth:sanctum')) {
        return $isAdmin
            ? ['bearer+admin', '`Authorization: Bearer <token>` belonging to an admin account']
            : ['bearer', '`Authorization: Bearer <token>`'];
    }
    if ($has('Authenticate:api') || $has('auth:api')) {
        return ['bearer', '`Authorization: Bearer <token>` (`api` guard)'];
    }
    if ($isAdmin) {
        return ['admin', 'Admin panel session'];
    }
    foreach (['Webhook', 'Signature'] as $needle) {
        if ($has($needle)) {
            return ['signature', 'Server-to-server: shared-secret signature header'];
        }
    }
    if ($has('ValidateSignature') || preg_grep('/^signed$/', $middleware)) {
        return ['signed', 'Signed URL (`signed`), no token'];
    }
    if ($has('LocalOnly')) {
        return ['local', 'Local environment only — not routable in production'];
    }

    return ['public', 'None'];
};

/* ------------------------------------------------------------------ */
/* Grouping                                                           */
/* ------------------------------------------------------------------ */

/**
 * Domains, in the order they appear in the document. Each entry lists the
 * first URI segment(s) that belong to it. A segment nobody claimed lands in
 * "Other" and is reported on stderr, so this map is extended deliberately
 * instead of silently rotting.
 */
$domains = [
    'Authentication & Sessions' => ['auth', 'account', 'recall-account', 'restore-account', 'register', 'login', 'guest',
        'firebase-config', 'bind', 'delete', 'delete-reasons', 'bootstrap', 'initial'],
    'Users & Profiles' => ['users', 'users2', 'user_info', 'profile', 'my-data', 'user-app-setting'],
    'Search & Discovery' => ['search'],
    'Moderation & Support' => ['report', 'tickets', 'official_messages', 'notifications', 'change-request'],
    'Platform, Config & Ops' => ['colors', 'config', 'health', 'queue', 'language', 'languages',
        'app-check', 'i18n', 'settings', 'update-configs', 'update-third-party-settings', 'keys-values',
        'legal', 'data-sources', 'dashboard'],
];

$segmentToDomain = [];
foreach ($domains as $title => $segments) {
    foreach ($segments as $segment) {
        $segmentToDomain[strtolower($segment)] = $title;
    }
}

$segmentOf = function (string $uri) use ($prefix): string {
    $parts = explode('/', $uri);
    array_shift($parts); // the api prefix
    $segment = $parts[0] ?? '';
    if (preg_match('/^v\d+$/', $segment) && isset($parts[1])) {
        $segment .= '/'.$parts[1];
    }

    return $segment;
};

/* ------------------------------------------------------------------ */
/* Collect                                                            */
/* ------------------------------------------------------------------ */

/** @var \Illuminate\Routing\Router $router */
$router = $app->make('router');

$endpoints = [];
$unmappedSegments = [];
$stats = ['auth' => [], 'undetermined' => [], 'closures' => 0, 'form_requests' => 0, 'inline' => 0];

/** @var IlluminateRoute $route */
foreach ($router->getRoutes() as $route) {
    $uri = $route->uri();
    if ($uri !== $prefix && ! str_starts_with($uri, $prefix.'/')) {
        continue;
    }

    $methods = array_values(array_diff($route->methods(), ['HEAD']));
    $middleware = array_merge($route->gatherMiddleware(), $router->gatherRouteMiddleware($route));
    $middleware = array_values(array_unique(array_filter($middleware, 'is_string')));

    [$authKey, $authText] = $classifyAuth($middleware);

    $controller = null;
    $handlerMethod = null;
    $location = null;
    $rules = [];
    $rulesFrom = null;
    $rulesConditional = false;
    $readsAuthContext = false;

    $action = $route->getAction();
    $scope = null;

    if (is_string($action['uses'] ?? null) && str_contains($action['uses'], '@')) {
        [$controller, $handlerMethod] = explode('@', $action['uses'], 2);
    } elseif (is_string($action['controller'] ?? null)) {
        $controller = $action['controller'];
        $handlerMethod = '__invoke';
        if (str_contains($controller, '@')) {
            [$controller, $handlerMethod] = explode('@', $controller, 2);
        }
    }

    if ($controller !== null && class_exists($controller) && method_exists($controller, $handlerMethod)) {
        try {
            $ref = new ReflectionMethod($controller, $handlerMethod);
            $file = (string) $ref->getFileName();
            $location = [ltrim(str_replace([$base.DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file), '/'), $ref->getStartLine()];
            $scope = $src->method($file, $handlerMethod, $ref->getStartLine());

            foreach ($ref->getParameters() as $param) {
                $type = $param->getType();
                if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                    continue;
                }
                $name = $type->getName();
                if (is_subclass_of($name, \Illuminate\Foundation\Http\FormRequest::class)) {
                    $fromRequest = $formRequestRules($name);
                    if ($fromRequest['rules'] !== []) {
                        $rules = $fromRequest['rules'];
                        $rulesConditional = $fromRequest['conditional'];
                        $rulesFrom = class_basename($name);
                        $stats['form_requests']++;
                    }
                    break;
                }
            }
        } catch (Throwable) {
            // Unreadable handler: the row still carries path, method and auth.
        }
    } else {
        $stats['closures']++;
        $uses = $action['uses'] ?? null;
        if ($uses instanceof Closure) {
            try {
                $ref = new ReflectionFunction($uses);
                $file = (string) $ref->getFileName();
                $location = [ltrim(str_replace([$base.DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file), '/'), $ref->getStartLine()];
                $scope = $src->closure($file, $ref->getStartLine());
            } catch (Throwable) {
            }
        }
    }

    if ($scope !== null) {
        if ($rules === []) {
            $inline = $inlineRules($scope);
            if ($inline['rules'] !== []) {
                $rules = $inline['rules'];
                $rulesConditional = $inline['conditional'];
                $rulesFrom = 'inline';
                $stats['inline']++;
            }
        }

        // No auth middleware does not always mean anonymous: a handler that
        // reads auth()/Auth::/$request->user() decides for itself, and the
        // middleware stack cannot tell us what it decides. Flag, never guess.
        if ($authKey === 'public') {
            foreach ($src->find($scope, Node\Expr\FuncCall::class) as $call) {
                if ($call->name instanceof Node\Name && $call->name->toLowerString() === 'auth') {
                    $readsAuthContext = true;
                }
            }
            foreach ($src->find($scope, Node\Expr\StaticCall::class) as $call) {
                if ($call->class instanceof Node\Name
                    && in_array(strtolower(class_basename($call->class->toString())), ['auth'], true)) {
                    $readsAuthContext = true;
                }
            }
            foreach ($src->find($scope, Node\Expr\MethodCall::class) as $call) {
                if ($call->name instanceof Node\Identifier && $call->name->toString() === 'user'
                    && $call->var instanceof Node\Expr\Variable && $call->var->name === 'request') {
                    $readsAuthContext = true;
                }
            }
        }
    }

    if ($authKey === 'public' && $readsAuthContext) {
        $authKey = 'unverified';
        $authText = 'Undetermined — no auth middleware, but the handler reads the authenticated user';
    }

    $segment = $segmentOf($uri);
    // a route a feature registers is filed under that feature (its controller lives in Modules/<Feature>); the rest by the map above
    $domain = is_string($controller ?? null) && preg_match('/^\\\\?Modules\\\\([A-Za-z0-9]+)\\\\/', $controller, $fm)
        ? 'Feature: '.$fm[1]
        : ($segmentToDomain[strtolower($segment)] ?? null);
    if ($domain === null) {
        $domain = 'Other';
        $unmappedSegments[$segment] = ($unmappedSegments[$segment] ?? 0) + 1;
    }

    $pathParams = [];
    foreach ($route->parameterNames() as $name) {
        $pathParams[$name] = [
            'optional' => str_contains($uri, '{'.$name.'?}'),
            'pattern' => $route->wheres[$name] ?? null,
        ];
    }

    $gates = [];
    foreach ($middleware as $m) {
        if (preg_match('/AppFeatureEnable:(.+)$/', $m, $mm)) {
            $gates[] = 'feature `'.$mm[1].'`';
        } elseif (str_contains($m, 'EnsureEmailIsVerified')) {
            $gates[] = 'verified email';
        } elseif (str_contains($m, 'IdempotencyKey')) {
            $gates[] = '`Idempotency-Key` header';
        } elseif (str_contains($m, 'GeneralBanMiddleware')) {
            $gates[] = 'ban check';
        } elseif (preg_match('/CheckUserBan:(.+)$/', $m, $mm)) {
            $gates[] = 'ban check (`'.$mm[1].'`)';
        } elseif (str_contains($m, 'CheckLatestToken')) {
            $gates[] = 'newest token only';
        } elseif (str_contains($m, 'AdminIpMiddleware')) {
            $gates[] = 'admin IP allowlist';
        }
    }
    $gates = array_values(array_unique($gates));

    // The global `throttle:api` bucket is on every route in this file; naming
    // it 653 times says nothing. It is documented once in the preamble, and
    // only a route's own tighter limit is worth a column.
    $throttle = null;
    foreach ($middleware as $m) {
        if (preg_match('/ThrottleRequests:(.+)$/', $m, $mm) && $mm[1] !== 'api') {
            $throttle = $mm[1];
        } elseif (preg_match('/AuthRateLimiter:(.+)$/', $m, $mm)) {
            $throttle = $mm[1].' (auth)';
        }
    }

    $stats['auth'][$authKey] = ($stats['auth'][$authKey] ?? 0) + 1;
    if ($authKey === 'unverified') {
        $stats['undetermined'][] = implode('|', $methods).' /'.$uri;
    }

    $endpoints[] = [
        'domain' => $domain,
        'segment' => $segment,
        'uri' => $uri,
        'methods' => $methods,
        'name' => $route->getName(),
        'auth_key' => $authKey,
        'auth_text' => $authText,
        'controller' => $controller,
        'handler' => $handlerMethod,
        'location' => $location,
        'path_params' => $pathParams,
        'rules' => $rules,
        'rules_from' => $rulesFrom,
        'rules_conditional' => $rulesConditional,
        'gates' => $gates,
        'throttle' => $throttle,
    ];
}

usort($endpoints, function (array $a, array $b) {
    return [$a['segment'], $a['uri'], $a['methods'][0] ?? ''] <=> [$b['segment'], $b['uri'], $b['methods'][0] ?? ''];
});

$byDomain = [];
foreach ($endpoints as $endpoint) {
    $byDomain[$endpoint['domain']][] = $endpoint;
}

$featureAreas = array_values(array_filter(array_keys($byDomain), fn ($d) => str_starts_with($d, 'Feature: ')));
sort($featureAreas);
$order = array_merge(array_keys($domains), $featureAreas, ['Other']);
uksort($byDomain, function (string $a, string $b) use ($order) {
    return array_search($a, $order, true) <=> array_search($b, $order, true);
});

/* ------------------------------------------------------------------ */
/* Render                                                             */
/* ------------------------------------------------------------------ */

require __DIR__.'/api-reference-render.php';

$markdown = renderReference($byDomain, $endpoints, $prefix, $stats);

if (! is_dir(dirname($outPath))) {
    mkdir(dirname($outPath), 0777, true);
}
file_put_contents($outPath, $markdown);

$authCounts = $stats['auth'];
ksort($authCounts);

fwrite(STDOUT, sprintf(
    "Wrote %s\n  %d endpoints in %d areas (%d handled by a closure)\n  auth: %s\n".
    "  request fields: %d endpoints from FormRequests, %d from inline validate()\n",
    $outPath,
    count($endpoints),
    count($byDomain),
    $stats['closures'],
    implode(', ', array_map(fn ($k, $v) => "$k=$v", array_keys($authCounts), $authCounts)),
    $stats['form_requests'],
    $stats['inline'],
));

if ($unmappedSegments !== []) {
    arsort($unmappedSegments);
    fwrite(STDERR, sprintf(
        "\n%d URI segment(s) are not in the domain map and were filed under \"Other\".\n".
        "Add them to \$domains in tools/api-reference.php:\n  %s\n",
        count($unmappedSegments),
        implode("\n  ", array_map(fn ($k, $v) => "$k ($v)", array_keys($unmappedSegments), $unmappedSegments)),
    ));
}
