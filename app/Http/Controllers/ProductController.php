<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Batch;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function create(Batch $batch): View
    {
        return view('products.create', ['batch' => $batch]);
    }

    public function store(ProductRequest $request, Batch $batch): RedirectResponse
    {
        return $this->save($request, $batch->products()->make());
    }

    public function edit(Product $product): View
    {
        return view('products.edit', ['product' => $product->load(['variants' => fn ($variants) => $variants->orderBy('id')]), 'batch' => $product->batch]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        return $this->save($request, $product);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->deleteUnlessOrdered();

        if ($product->image_path !== null) {
            Storage::disk('public')->delete($product->image_path);
        }

        return to_route('batches.show', $product->batch_id)->with('status', __('Product deleted.'));
    }

    private function save(ProductRequest $request, Product $product): RedirectResponse
    {
        $oldImage = $product->image_path;

        $product->fill($request->safe()->only(['name', 'price', 'quota']));

        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $path = $image->store('products', 'public');

            if ($path === false) {
                return back()->withInput()->withErrors(['image' => __('The image could not be saved. Please try again.')]);
            }

            $product->image_path = $path;
        }

        DB::transaction(function () use ($request, $product) {
            $product->save();
            $this->syncVariants($product, $request->validated('variants', []));
        });

        if ($oldImage !== null && $oldImage !== $product->image_path) {
            Storage::disk('public')->delete($oldImage);
        }

        return to_route('batches.show', $product->batch_id)->with('status', __('Product saved.'));
    }

    /**
     * Existing variants are updated in place, so ordered items keep pointing at their variant.
     *
     * @param  array<int, array{id?: int|string|null, name: string, extra_price?: int|string|null}>  $variants
     */
    private function syncVariants(Product $product, array $variants): void
    {
        $product->variants()->whereNotIn('id', array_filter(array_column($variants, 'id')))->delete();

        foreach ($variants as $variant) {
            $attributes = ['name' => $variant['name'], 'extra_price' => (int) ($variant['extra_price'] ?? 0)];

            if (isset($variant['id'])) {
                $product->variants()->whereKey($variant['id'])->update($attributes);
            } else {
                $product->variants()->create($attributes);
            }
        }
    }
}
