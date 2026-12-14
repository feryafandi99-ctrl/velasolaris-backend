<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private function buildUniqueSlug(string $name, ?int $ignoreProductId = null): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        $counter = 2;

        while (
            Product::where('slug', $slug)
                ->when(
                    $ignoreProductId,
                    fn ($q) => $q->where('product_id', '!=', $ignoreProductId)
                )
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function resolveSpecifications(Request $request, array $validated): ?array
    {
        if ($request->filled('specifications_json')) {
            $decoded = json_decode((string) $request->input('specifications_json'), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $validated['specifications'] ?? null;
    }

    public function index(Request $request)
    {
        $type = $request->query('product_type');
        $perPage = min(200, max(1, (int) $request->query('per_page', 100)));

        $products = Product::with('category')
            ->when(
                in_array($type, ['package', 'component'], true),
                fn ($query) => $query->where('product_type', $type)
            )
            ->orderByRaw("CASE WHEN product_type = 'package' THEN 0 ELSE 1 END")
            ->orderBy('product_id')
            ->paginate($perPage);

        return ProductResource::collection($products);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,category_id',
            'product_type' => 'nullable|in:package,component',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'img' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'specifications' => 'nullable|array',
            'specifications_json' => 'nullable|string',
            'energy_per_day' => 'nullable|numeric|min:0',
            'estimated_savings_month' => 'nullable|numeric|min:0',
        ]);

        $validated['product_type'] = $validated['product_type'] ?? 'package';
        $validated['slug'] = $this->buildUniqueSlug($validated['name']);
        $resolvedSpecs = $this->resolveSpecifications($request, $validated);
        if ($resolvedSpecs !== null) {
            $validated['specifications'] = $resolvedSpecs;
        }
        unset($validated['specifications_json']);

        if ($request->hasFile('img')) {
            $validated['img'] = $request->file('img')
                ->store('products', 'public');
        }

        $product = Product::create($validated);

        return (new ProductResource($product->load('category')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product)
    {
        return new ProductResource($product->load('category'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,category_id',
            'product_type' => 'nullable|in:package,component',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'img' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'specifications' => 'nullable|array',
            'specifications_json' => 'nullable|string',
            'energy_per_day' => 'nullable|numeric|min:0',
            'estimated_savings_month' => 'nullable|numeric|min:0',
        ]);

        $validated['product_type'] =
            $validated['product_type'] ?? ($product->product_type ?: 'package');
        $validated['slug'] =
            $validated['name'] === $product->name && $product->slug
                ? $product->slug
                : $this->buildUniqueSlug($validated['name'], $product->product_id);

        $resolvedSpecs = $this->resolveSpecifications($request, $validated);
        if ($resolvedSpecs !== null) {
            $validated['specifications'] = $resolvedSpecs;
        }
        unset($validated['specifications_json']);

        if ($request->hasFile('img')) {
            if ($product->img) {
                Storage::disk('public')->delete($product->img);
            }

            $validated['img'] = $request->file('img')
                ->store('products', 'public');
        }

        $product->update($validated);

        return new ProductResource($product->load('category'));
    }

    public function destroy(Product $product)
    {
        if ($product->img) {
            Storage::disk('public')->delete($product->img);
        }

        $product->delete();

        return response()->json([
            'message' => 'Produk berhasil dihapus.',
        ]);
    }
}
