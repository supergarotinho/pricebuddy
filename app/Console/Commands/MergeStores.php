<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\Url;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Merges the stores that are the same retailer into one.
 *
 * The setup command used to look a store up by the slug of the preset, and the
 * slug of a store is written by the model from its name, so a preset whose slug
 * is not the slug of its name ("magazineluiza-br" and "magazine-luiza") created
 * a new store on every run.
 *
 * This command puts the URLs, the prices and the research of the copies in the
 * store that stays and removes the copies. Nothing changes without --force:
 * the command shows what it would do.
 */
class MergeStores extends Command
{
    const COMMAND = 'buddy:stores-merge';

    /**
     * The name and signature of the console command.
     */
    protected $signature = self::COMMAND
        .' {--force : Apply the merge. Without it the command only shows what it would do}'
        .' {--keep= : The slug of the store that stays, when the group has more than one}';

    /**
     * The console command description.
     */
    protected $description = 'Merge the stores that are the same retailer into one';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $groups = $this->groups();

        if ($groups === []) {
            $this->info('No store is duplicated.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');

        if (! $force) {
            $this->warn('Nothing was changed. Run it again with --force to apply the merge.');
        }

        foreach ($groups as $key => $stores) {
            $keeper = $this->keeper($stores);

            $this->components->twoColumnDetail('Store', $keeper->name);
            $this->components->twoColumnDetail('Keeps', $keeper->slug.' ('.$key.')');

            foreach ($stores->reject(fn (Store $store): bool => $store->is($keeper)) as $duplicate) {
                $this->merge($keeper, $duplicate, $force);
            }
        }

        return self::SUCCESS;
    }

    /**
     * The groups of stores that are the same retailer.
     *
     * Two stores are the same retailer when they share a domain, so the groups
     * are built from the domains and not from the name: a copy that has only
     * one of the domains of the store is still a copy of it.
     *
     * @return array<string, Collection<int, Store>>
     */
    protected function groups(): array
    {
        $stores = Store::query()->orderBy('id')->get();

        // The domains of every store, and the group of each one.
        $domains = [];
        $group = [];

        foreach ($stores as $store) {
            $storeDomains = $this->domains($store);
            $key = $storeDomains === []
                ? 'slug:'.(string) preg_replace('/-\d+$/', '', (string) $store->slug)
                : implode(', ', $storeDomains);

            $group[$store->id] = $key;

            foreach ($storeDomains as $domain) {
                $domains[$domain][] = $store->id;
            }
        }

        // A store that shares a domain with another one is in the group of the
        // first of them.
        foreach ($domains as $shared) {
            $first = (string) reset($shared);

            foreach ($shared as $id) {
                $group[$id] = $group[$first];
            }
        }

        $groups = [];

        foreach ($stores as $store) {
            $groups[$group[$store->id]][] = $store;
        }

        return array_filter(
            array_map(fn (array $stores): Collection => collect($stores), $groups),
            fn (Collection $stores): bool => $stores->count() > 1
        );
    }

    /**
     * The domains of a store, in lower case and in order.
     *
     * @return array<int, string>
     */
    protected function domains(Store $store): array
    {
        return collect($store->domains ?? [])
            ->pluck('domain')
            ->filter()
            ->map(fn (mixed $domain): string => strtolower(trim((string) $domain)))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The store of the group that stays: the one of --keep, or the oldest one.
     *
     * @param  Collection<int, Store>  $stores
     */
    protected function keeper(Collection $stores): Store
    {
        $keep = trim((string) $this->option('keep'));

        if ($keep !== '') {
            $chosen = $stores->firstWhere('slug', $keep);

            if ($chosen instanceof Store) {
                return $chosen;
            }

            $this->warn('The store "'.$keep.'" is not in every group, so the oldest store of the other groups stays.');
        }

        return $stores->sortBy('id')->first();
    }

    /**
     * Put the URLs, the prices and the research of a copy in the store that
     * stays, and remove the copy.
     */
    protected function merge(Store $keeper, Store $duplicate, bool $force): void
    {
        $moved = 0;
        $merged = 0;
        $prices = 0;

        foreach ($duplicate->urls()->get() as $url) {
            $prices += $url->prices()->count();

            // The same product and the same URL is already in the store that
            // stays, so the prices of the copy go to the URL that stays and the
            // URL of the copy is removed.
            $target = $keeper->urls()
                ->where('product_id', $url->product_id)
                ->where('url_normalized', $url->url_normalized)
                ->first();

            if ($target instanceof Url) {
                $merged++;

                if ($force) {
                    $url->prices()->update(['url_id' => $target->id, 'store_id' => $keeper->id]);
                    $url->delete();
                }

                continue;
            }

            $moved++;

            if ($force) {
                $url->store_id = $keeper->id;
                $url->save();
                $url->prices()->update(['store_id' => $keeper->id]);
            }
        }

        if ($force) {
            // A price of the copy whose URL is not one of its URLs still has to
            // follow the store that stays.
            DB::table('prices')->where('store_id', $duplicate->id)->update(['store_id' => $keeper->id]);
            DB::table('url_research')->where('store_id', $duplicate->id)->update(['store_id' => $keeper->id]);

            $duplicate->delete();
        }

        $this->components->twoColumnDetail(
            $duplicate->slug,
            sprintf('%d URLs moved, %d URLs merged, %d prices', $moved, $merged, $prices)
        );
    }
}
