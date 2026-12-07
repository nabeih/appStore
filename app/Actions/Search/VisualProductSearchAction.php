<?php

namespace App\Actions\Search;

use App\Contracts\Search\ImageEmbeddingIndex;
use App\Contracts\Search\ImageEmbeddingProvider;
use App\Models\ProductImage;
use App\Models\ProductImageEmbedding;
use App\Models\User;
use App\Support\Sales\OperationContext;
use App\Support\Search\LocalProductImagePath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Throwable;

class VisualProductSearchAction
{
    public function __construct(private ImageEmbeddingProvider $provider, private ImageEmbeddingIndex $index,
        private ProductSearchAction $products, private LocalProductImagePath $paths,
        private QueueImageEmbeddingAction $queue) {}

    /** @return list<array<string, mixed>> */
    public function execute(User $actor, UploadedFile $image, int $branchId): array
    {
        Gate::forUser($actor)->authorize('catalog.search');
        Gate::forUser($actor)->authorize('inventory.view');
        OperationContext::branch($actor, $branchId, 'inventory.view');
        abort_unless(config('product_search.visual_enabled') && $this->provider->available() && $this->index->available(), 503, 'البحث البصري غير مفعّل. لم يُثبت نموذج أو مزود معتمد.');
        $details = @getimagesize($image->getPathname());
        abort_unless($image->isValid() && $image->getSize() <= 4 * 1024 * 1024 && $details && $details[0] * $details[1] <= 16_000_000
            && max($details[0], $details[1]) / min($details[0], $details[1]) <= 20
            && in_array($details[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true), 422, 'صورة البحث غير صالحة أو تتجاوز الحدود.');
        $allowedImageIds = $this->products->query($actor, ['branch_id' => $branchId])->setEagerLoads([])
            ->join('product_variants as visual_variants', 'visual_variants.id', '=', 'inventories.product_variant_id')
            ->join('product_images as visual_images', function (JoinClause $join): void {
                $join->on('visual_images.product_id', '=', 'visual_variants.product_id')
                    ->on('visual_images.color_id', '=', 'visual_variants.color_id');
            })->reorder()->distinct()->pluck('visual_images.id')->all();
        if ($allowedImageIds === []) {
            return [];
        }
        $uploadHash = hash_file('sha256', $image->getPathname());
        $exact = ProductImageEmbedding::query()->where('model_version', $this->provider->version())
            ->where('status', 'ready')->where('image_hash', $uploadHash)
            ->whereIn('product_image_id', $allowedImageIds)->with('image')->get()
            ->filter(function (ProductImageEmbedding $record) use ($uploadHash): bool {
                if (! $record->image || $record->image_path !== $record->image->image_path) {
                    return false;
                }
                try {
                    return hash_equals($uploadHash, hash_file('sha256', $this->paths->resolve($record->image_path)));
                } catch (Throwable) {
                    return false;
                }
            })->map(fn (ProductImageEmbedding $record): array => ['image_id' => $record->product_image_id, 'score' => 1.0])->all();

        if ($exact !== []) {
            $matches = $exact;
        } else {
            try {
                $embedding = $this->provider->embed($image->getPathname());
            } catch (Throwable) {
                abort(503, 'خدمة البحث بالصورة مشغولة أو غير متصلة. أعد المحاولة بعد قليل.');
            }
            abort_if($embedding === [] || count($embedding) > 4096 || collect($embedding)->contains(fn ($value) => ! is_numeric($value) || ! is_finite((float) $value)), 503, 'استجابة مزود الصور غير صالحة.');
            $matches = $this->index->nearest($embedding, $this->provider->version(), $allowedImageIds, 50);
        }
        $validMatches = [];
        $sources = ProductImage::query()->whereIn('id', array_column($matches, 'image_id'))
            ->whereIn('id', $allowedImageIds)->get()->keyBy('id');
        $records = $exact === [] ? ProductImageEmbedding::query()->where('model_version', $this->provider->version())
            ->whereIn('product_image_id', array_column($matches, 'image_id'))->get()->keyBy('product_image_id') : collect();
        foreach ($matches as $match) {
            $source = $sources->get($match['image_id'] ?? null);
            $score = $match['score'] ?? null;
            if (! $source instanceof ProductImage || ! is_numeric($score) || ! is_finite((float) $score)) {
                continue;
            }
            if ($exact === [] && $score < config('product_search.minimum_similarity')) {
                continue;
            }
            $record = $records->get($source->id);
            if ($record instanceof ProductImageEmbedding) {
                try {
                    $currentHash = hash_file('sha256', $this->paths->resolve($source->image_path));
                    if ($record->image_path !== $source->image_path || ! hash_equals($record->image_hash, $currentHash)) {
                        $this->queue->execute($source->id);

                        continue;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
            $validMatches[] = ['source' => $source, 'score' => (float) $score];
        }
        $ranked = [];
        $bestScore = max(array_column($validMatches, 'score') ?: [0.0]);
        foreach ($validMatches as $match) {
            $source = $match['source'];
            $score = $match['score'];
            if ($exact === [] && $score < $bestScore - config('product_search.maximum_similarity_gap')) {
                continue;
            }
            if (! isset($ranked[$source->product_id]) || $ranked[$source->product_id]['score'] < $score) {
                $ranked[$source->product_id] = ['product_id' => $source->product_id, 'image_id' => $source->id,
                    'color_id' => $source->color_id, 'image_url' => $source->thumbnail_url, 'score' => (float) $score];
            }
        }

        $stocks = $this->products->query($actor, ['branch_id' => $branchId])
            ->whereHas('productVariant', fn (Builder $variant) => $variant->whereIn('product_id', array_keys($ranked)))->get();

        return collect($ranked)->sortByDesc('score')->take(5)->values()->map(function (array $match) use ($stocks, $actor): array {
            $variants = $stocks->filter(fn ($stock) => $stock->productVariant->product_id === $match['product_id'])
                ->sortByDesc(fn ($stock): int => (int) ($stock->productVariant->color_id === $match['color_id']))
                ->map(function ($stock) use ($actor, $match): array {
                    $variant = $this->products->describe($stock, $actor);
                    if ($variant['color_id'] === $match['color_id']) {
                        $variant['image_url'] = $match['image_url'];
                    }

                    return $variant;
                })->values()->all();

            return $match + ['variants' => $variants, 'notice' => 'تشابه محتمل؛ اختر المنتج واللون والمقاس بنفسك.'];
        })->all();
    }
}
