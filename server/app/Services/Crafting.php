<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\BlueprintProgress;
use App\Models\Item;
use App\Models\MinigameSession;
use App\Models\User;
use App\Support\Minigames\Yarn;
use Illuminate\Support\Facades\DB;

/** Blueprints: the player picks an item, wins mini-games for tokens, and enough tokens make the item. */
class Crafting
{
    public function __construct(private Yarn $yarn, private Inventory $inventory) {}

    public function overview(User $user): array
    {
        $needed = config('porchlings.blueprints.items');
        $items = Item::whereIn('slug', array_keys($needed))->get()->keyBy('slug');
        $progress = BlueprintProgress::where('user_id', $user->id)->get()->keyBy('item_id');
        $active = $user->blueprint_item_id ? Item::find($user->blueprint_item_id)?->slug : null;

        return [
            'active' => $active,
            'wins_today' => $this->winsToday($user),
            'daily_wins' => (int) config('porchlings.blueprints.daily_wins'),
            'items' => collect($needed)->filter(fn ($n, $slug) => $items->has($slug))
                ->map(fn ($n, $slug) => [
                    'item' => $slug,
                    'name' => $items[$slug]->name,
                    'type' => $items[$slug]->type,
                    'tokens' => (int) ($progress->get($items[$slug]->id)?->tokens ?? 0),
                    'needed' => (int) $n,
                ])->values()->all(),
        ];
    }

    public function choose(User $user, string $slug): void
    {
        $user->forceFill(['blueprint_item_id' => $this->blueprintItem($slug)->id])->save();
    }

    public function start(User $user): array
    {
        if (! $user->blueprint_item_id) {
            throw new GameRuleException('no_blueprint', 'Pick something to make first.');
        }
        // After the daily cap the game is still there to play, just without a token.
        $practice = $this->winsToday($user) >= (int) config('porchlings.blueprints.daily_wins');
        // One open game at a time: starting again ends the previous one.
        MinigameSession::where('user_id', $user->id)->whereNull('finished_at')->update(['finished_at' => now()]);
        $puzzle = $this->yarn->generate((int) config('porchlings.yarn.lines'), (float) config('porchlings.yarn.min_node_gap'), (float) config('porchlings.yarn.min_edge_gap'));
        $session = MinigameSession::create([
            'user_id' => $user->id, 'item_id' => $user->blueprint_item_id, 'type' => 'yarn', 'puzzle' => $puzzle + ['practice' => $practice],
        ]);

        return ['session' => $session->id, 'type' => 'yarn', 'practice' => $practice, 'nodes' => $puzzle['nodes'], 'edges' => $puzzle['edges']];
    }

    /** Checks the final layout; a real win gives one token, and a full set crafts the item. */
    public function finish(User $user, string $sessionId, array $positions): array
    {
        return DB::transaction(function () use ($user, $sessionId, $positions) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $s = MinigameSession::whereKey($sessionId)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $s || $s->finished_at) {
                throw new GameRuleException('no_session', 'This game is over. Start a new one.');
            }
            $age = $s->created_at->diffInSeconds(now());
            if ($age > 60 * (int) config('porchlings.blueprints.session_minutes')) {
                $s->forceFill(['finished_at' => now()])->save();
                throw new GameRuleException('no_session', 'This game is over. Start a new one.');
            }
            // The cap is checked again at the finish: a game started before it was reached gives no token after.
            $practice = ($s->puzzle['practice'] ?? false) || $this->winsToday($user) >= (int) config('porchlings.blueprints.daily_wins');
            $nodes = $s->puzzle['nodes'];
            $edges = $s->puzzle['edges'];
            $pts = $this->cleanPositions($positions, count($nodes));
            $won = $pts !== null
                && $age >= (int) config('porchlings.blueprints.min_seconds')
                && $this->yarn->solved($pts, $edges, (float) config('porchlings.yarn.min_node_gap'), (float) config('porchlings.yarn.min_edge_gap'));
            // A practice win is recorded as not won, so it never counts towards the daily cap.
            $s->forceFill(['finished_at' => now(), 'won' => $won && ! $practice])->save();
            if (! $won || $practice) {
                return ['won' => $won, 'practice' => $practice];
            }

            $item = Item::findOrFail($s->item_id);

            return ['won' => true, 'practice' => false] + $this->addToken($user, $item);
        });
    }

    /**
     * One token towards an item's blueprint; a full set makes the item. Call inside a transaction.
     *
     * @return array{item: string, tokens: int, needed: int, crafted: ?string}
     */
    public function addToken(User $user, Item $item): array
    {
        $needed = (int) (config('porchlings.blueprints.items')[$item->slug] ?? 0);
        $p = BlueprintProgress::firstOrCreate(['user_id' => $user->id, 'item_id' => $item->id]);
        $p->tokens++;
        $crafted = null;
        if ($needed > 0 && $p->tokens >= $needed) {
            $p->tokens -= $needed;
            $p->crafted++;
            $this->inventory->add($user, $item);
            $crafted = $item->slug;
        }
        $p->save();

        return ['item' => $item->slug, 'tokens' => $p->tokens, 'needed' => $needed, 'crafted' => $crafted];
    }

    private function winsToday(User $user): int
    {
        return MinigameSession::where('user_id', $user->id)->where('won', true)
            ->where('finished_at', '>=', now('UTC')->startOfDay())->count();
    }


    private function blueprintItem(string $slug): Item
    {
        if (! array_key_exists($slug, config('porchlings.blueprints.items'))) {
            throw new GameRuleException('no_blueprint', 'There is no blueprint for that.');
        }

        return Item::where('slug', $slug)->firstOrFail();
    }

    /** @return list<array{0: float, 1: float}>|null */
    private function cleanPositions(array $positions, int $n): ?array
    {
        if (count($positions) !== $n || ! array_is_list($positions)) {
            return null;
        }
        $out = [];
        foreach ($positions as $p) {
            if (! is_array($p) || count($p) !== 2 || ! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null)) {
                return null;
            }
            $x = (float) $p[0];
            $y = (float) $p[1];
            if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
                return null;
            }
            $out[] = [$x, $y];
        }

        return $out;
    }
}
