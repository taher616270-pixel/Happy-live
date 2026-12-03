<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the ranked feed keeps: one share for each (moment, person); the counts, points and score of each moment (read from an index, so a request
 * never scores the table); the coins of each gift on a moment (written with the moment's own gift row); and the time a moment was last shown to a person (a moment is not shown again within the day while others are left).
 * The score of every moment that exists is written here from its counts, in slices of ids. Nothing of the other tables is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_moments__shares')) {
            Schema::create('f_moments__shares', function (Blueprint $table) {
                $table->id();
                $table->foreignId('moment_id')->constrained('moment')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->timestamp('created_at')->nullable();
                $table->unique(['moment_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('f_moments__gift_values')) {
            Schema::create('f_moments__gift_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('moment_id')->constrained('moment')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('coins');
                $table->timestamp('created_at')->nullable();
                $table->index('moment_id');
            });
        }

        if (! Schema::hasTable('f_moments__scores')) {
            Schema::create('f_moments__scores', function (Blueprint $table) {
                $table->unsignedBigInteger('moment_id')->primary();
                $table->unsignedInteger('likes_n')->default(0);
                $table->unsignedInteger('comments_n')->default(0);
                $table->unsignedInteger('shares_n')->default(0);
                $table->unsignedBigInteger('gift_coins')->default(0);
                $table->double('points')->default(0);
                $table->double('score')->default(0);
                $table->timestamp('scored_at')->nullable();
                $table->index('score');
                $table->index('points');
                $table->foreign('moment_id')->references('id')->on('moment')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('f_moments__shown')) {
            Schema::create('f_moments__shown', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('moment_id');
                $table->timestamp('shown_at');
                $table->primary(['user_id', 'moment_id']);
                $table->index(['user_id', 'shown_at']);
                $table->foreign('moment_id')->references('id')->on('moment')->cascadeOnDelete();
            });
        }

        $this->fill();
    }

    /**
     * the counts, points and score of every moment that exists, slice by slice of ids so no statement holds the moment table.
     * The numbers are written out as they were when this migration was written (a later change to the ranking must not change what this one did).
     */
    private function fill(): void
    {
        $slice = 2000;
        $from = (int) DB::table('moment')->min('id');
        $max = (int) DB::table('moment')->max('id');
        for ($low = $from; $low <= $max; $low += $slice) {
            $high = $low + $slice - 1;
            DB::table('f_moments__scores')->insertUsing(
                ['moment_id'],
                DB::table('moment as m')->whereBetween('m.id', [$low, $high])
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('f_moments__scores as s')->whereColumn('s.moment_id', 'm.id'))
                    ->select('m.id'),
            );
            DB::update(
                'update f_moments__scores s set'
                . ' s.likes_n = (select count(*) from moment_user_likes x where x.moment_id = s.moment_id),'
                . ' s.comments_n = (select count(*) from moment_user_comments x where x.moment_id = s.moment_id),'
                . ' s.shares_n = (select count(*) from f_moments__shares x where x.moment_id = s.moment_id),'
                . ' s.gift_coins = (select coalesce(sum(x.coins), 0) from f_moments__gift_values x where x.moment_id = s.moment_id)'
                . ' where s.moment_id between ? and ?',
                [$low, $high],
            );
            $now = now();
            // points = likes x 1 + comments x 2 + shares x 3 + views x 0.1 + 2 x log10(1 + gift coins); score = points / (age hours + 2) ^ 1.5
            $points = 's.likes_n * ? + s.comments_n * ? + s.shares_n * ? + m.views_count * ? + ? * log10(1 + s.gift_coins)';
            $pointBindings = [1.0, 2.0, 3.0, 0.1, 2.0];
            DB::update(
                'update f_moments__scores s join moment m on m.id = s.moment_id set s.points = ' . $points
                . ', s.score = (' . $points . ') / pow(greatest(timestampdiff(second, m.created_at, ?), 0) / 3600 + ?, ?), s.scored_at = ? where s.moment_id between ? and ?',
                [...$pointBindings, ...$pointBindings, $now, 2.0, 1.5, $now, $low, $high],
            );
        }
    }

    public function down(): void
    {
        // what can be worked out again goes; the shares and the gifts' coins are what people did, and stay
        Schema::dropIfExists('f_moments__shown');
        Schema::dropIfExists('f_moments__scores');
    }
};
