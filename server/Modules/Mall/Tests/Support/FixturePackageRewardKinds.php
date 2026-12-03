<?php

namespace Modules\Mall\Tests\Support;

use App\Admin\Support\RewardKind;
use App\Admin\Support\RewardKinds;
use Closure;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;

/**
 * Stands in for the three features that register a super-package reward kind (store, vip, badges), so the screen's own tests do not
 * depend on which features are installed. install() forgets every real registration first.
 */
final class FixturePackageRewardKinds implements RewardKind
{
    public function __construct(
        private string $type,
        private int $order,
        private string $field,
        private Closure $add,
        private ?Closure $labels = null,
    ) {
    }

    /** the registry is process-wide and the next test's application boot registers the real kinds: forget these when this test ends */
    public static function install(callable $beforeTestEnds): void
    {
        RewardKinds::flush();
        $beforeTestEnds(static fn () => RewardKinds::flush());
        RewardKinds::register(new self('ware', 10, 'target1', fn (Form $f) => $f->belongsTo('target1', \Modules\Mall\Admin\Selectables\WaresByType::class, 'ware'),
            fn (array $ids) => DB::table('wares')->whereIn('id', $ids)->get()->mapWithKeys(fn ($w) => [$w->id => ['name' => $w->name, 'image' => $w->img2 ?? null]])->all()));
        RewardKinds::register(new self('badge', 20, 'target5', fn (Form $f) => $f->belongsTo('target5', \Modules\Badge\Admin\Selectables\Badges::class, 'badge')));
        RewardKinds::register(new self('vip', 30, 'target2', fn (Form $f) => $f->select('target2', 'vips')->options([1 => 'v']),
            fn (array $ids) => DB::table('o_vips')->whereIn('id', $ids)->get()->mapWithKeys(fn ($v) => [$v->id => ['name' => $v->name, 'image' => null]])->all()));
    }

    public function type(): string
    {
        return $this->type;
    }

    public function label(): string
    {
        return $this->type;
    }

    public function order(): int
    {
        return $this->order;
    }

    public function field(): string
    {
        return $this->field;
    }

    public function labels(array $ids): array
    {
        return $this->labels ? ($this->labels)($ids) : [];
    }

    public function addField(Form $form): void
    {
        ($this->add)($form);
    }
}
