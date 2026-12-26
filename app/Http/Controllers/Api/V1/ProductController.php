<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Http\Resources\ProductResource;
use App\Http\Traits\ApiResponse;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;


class ProductController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of the resource.
     */
    
        public function index(Request $request)
        {
            $request->validate([
                'search' => 'nullable|string|max:100',
                'category_id' => 'nullable|integer|exists:categories,id',
                'min_price' => 'nullable|numeric|min:0',
                'max_price' => 'nullable|numeric|min:0|gte:min_price',
                'sort' => 'nullable|in:name,-name,price,-price,created_at,-created_at',
                'per_page' => 'nullable|integer|min:1|max:100',
            ]);

            // Generate unique cache key for filters and pagination
            $filters = $request->query();

            ksort($filters);

            $version = Cache::get('products:index:version', 1);

            $cacheKey = 'products:index:v' . $version . ':' . md5(json_encode($filters));

            $products = Cache::remember(
                $cacheKey,
                now()->addMinutes(10),
                function () use ($request) {

                    $query = Product::with('category');

                    if ($request->filled('search')) {
                        $query->where('name', 'LIKE', '%' . $request->search . '%');
                    }

                    if ($request->filled('category_id')) {
                        $query->where('category_id', $request->category_id);
                    }

                    if ($request->filled('min_price')) {
                        $query->where('price', '>=', $request->min_price);
                    }

                    if ($request->filled('max_price')) {
                        $query->where('price', '<=', $request->max_price);
                    }

                    // Sorting
                    $sort = $request->input('sort', '-created_at');

                    $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

                    $column = ltrim($sort, '-');

                    $query->orderBy($column, $direction);

                    return $query->paginate(
                        $request->input('per_page', 10)
                    );
                }
            );

            return $this->paginatedResponse(
                ProductResource::collection($products),
                'Products fetched successfully'
            );
        }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request)
    {
        $this->authorize('create', Product::class);

        $validated = $request->validated();

        if ($request->hasFile('image')) {
            $validated['image_url'] = $request->file('image')
                ->store('products', 'public');
        }

        unset($validated['image']);

        $product = Product::create($validated);

        $this->clearProductListCache();

        return $this->successResponse(
            new ProductResource($product),
            'Product created successfully',
            201
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product)
    {
        return $this->successResponse(
            new ProductResource($product),
            'Product fetched successfully'
        );
    }

    /**
     * Update the specified resource in storage.
     */
   public function update(UpdateProductRequest $request, Product $product)
    {
        $this->authorize('update', $product);

        $validated = $request->validated();

        if ($request->hasFile('image')) {

            // Delete old image
            if ($product->image_url) {
                Storage::disk('public')->delete($product->image_url);
            }

            // Upload new image
            $validated['image_url'] = $request->file('image')
                ->store('products', 'public');
        }

        unset($validated['image']);

        $product->update($validated);

        $this->clearProductListCache();

        return $this->successResponse(
            new ProductResource($product->fresh()),
            'Product updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
        $this->authorize('delete', $product);

        if ($product->image_url) {
            Storage::disk('public')->delete($product->image_url);
        }

        $product->delete();

        $this->clearProductListCache();

        return response()->noContent();
    }

    public function categoryProducts(Category $category)
    {
        $products = $category->products()
            ->with('category')
            ->latest()
            ->paginate(10);

        return $this->paginatedResponse(
            ProductResource::collection($products),
            'Category products fetched successfully'
        );
    }

    private function clearProductListCache(): void
    {
        Cache::add(
            'products:index:version',
            1,
            now()->addYears(10)
        );

        Cache::increment('products:index:version');
    }
}
