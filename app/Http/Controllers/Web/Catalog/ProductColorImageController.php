<?php

namespace App\Http\Controllers\Web\Catalog;

use App\Actions\Catalog\MigrateProductImageAction;
use App\Actions\Catalog\ProcessProductImageAction;
use App\Actions\Catalog\StoreProductColorImagesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductColorImagesRequest;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductColorImageController extends Controller
{
    public function index(Product $product): JsonResponse
    {
        return $this->images($product);
    }

    public function store(StoreProductColorImagesRequest $request, Product $product, StoreProductColorImagesAction $store): JsonResponse
    {
        $saved = [];
        try {
            DB::transaction(function () use ($request, $product, $store, &$saved): void {
                DB::table('product_code_counters')->where('id', 1)->lockForUpdate()->first();
                $current = Product::whereKey($product->id)->where('is_active', true)->lockForUpdate()->firstOrFail();
                $saved = $store->execute($current, $request->validated('images'));
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($saved);
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['images' => 'أُضيفت صورة لهذا اللون في عملية أخرى. حدّث قائمة الصور.']);
            }
            throw $exception;
        }

        return $this->images($product);
    }

    private function images(Product $product): JsonResponse
    {
        $product->loadMissing('variants.color');

        return response()->json(['data' => $product->images()->get()->map(fn ($image): array => ['id' => $image->id, 'color_id' => $image->color_id,
            'is_primary' => $image->is_primary, 'sort_order' => $image->sort_order, 'url' => $image->thumbnail_url,
            'thumbnail_url' => $image->thumbnail_url, 'optimized_url' => $image->optimized_url]),
            'product' => ['image_url' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
                'colors' => $product->variants->unique('color_id')->map(fn ($variant): array => ['id' => $variant->color_id, 'name' => $variant->color?->name,
                    'hex' => $variant->color?->display_hex])->values()]]);
    }

    public function update(Request $request, Product $product, ProductImage $image): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:primary,up,down,replace'],
            'image' => ['required_if:action,replace', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);
        $saved = [];
        try {
            DB::transaction(function () use ($product, $image, $data, &$saved): void {
                Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
                $current = ProductImage::whereKey($image->id)->where('product_id', $product->id)->lockForUpdate()->firstOrFail();
                $siblings = ProductImage::where('product_id', $product->id)->where('color_id', $current->color_id)
                    ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
                if ($data['action'] === 'primary') {
                    ProductImage::where('product_id', $product->id)->where('color_id', $current->color_id)->update(['is_primary' => false]);
                    $current->update(['is_primary' => true]);
                } elseif (in_array($data['action'], ['up', 'down'], true)) {
                    $position = $siblings->search(fn (ProductImage $item): bool => $item->id === $current->id);
                    $other = $siblings->get($position + ($data['action'] === 'up' ? -1 : 1));
                    if ($other) {
                        $otherOrder = $other->sort_order;
                        $other->update(['sort_order' => $current->sort_order]);
                        $current->update(['sort_order' => $otherOrder]);
                    }
                } else {
                    $oldPaths = [$current->image_path, $current->thumbnail_path];
                    $paths = app(ProcessProductImageAction::class)->upload($data['image']);
                    $saved = array_values($paths);
                    $current->update($paths);
                    DB::afterCommit(fn () => app(MigrateProductImageAction::class)->retire($oldPaths));
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($saved);
            throw $exception;
        }

        return $this->images($product);
    }

    public function destroy(Product $product, ProductImage $image): JsonResponse
    {
        DB::transaction(function () use ($product, $image): void {
            Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $current = ProductImage::whereKey($image->id)->where('product_id', $product->id)->lockForUpdate()->firstOrFail();
            $oldPaths = [$current->image_path, $current->thumbnail_path];
            $colorId = $current->color_id;
            $wasPrimary = $current->is_primary;
            $current->delete();
            if ($wasPrimary) {
                ProductImage::where('product_id', $product->id)->where('color_id', $colorId)
                    ->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
            }
            DB::afterCommit(fn () => app(MigrateProductImageAction::class)->retire($oldPaths));
        });

        return $this->images($product);
    }
}
