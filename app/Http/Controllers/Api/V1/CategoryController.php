<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Traits\ApiResponse;
use App\Models\Category;

class CategoryController extends Controller
{
    use ApiResponse;

    // Get all categories
    public function index()
    {
        return $this->successResponse(
            CategoryResource::collection(Category::latest()->get()),
            'Categories fetched successfully'
        );
    }

    // Create category
    public function store(StoreCategoryRequest $request)
    {
        $this->authorize('create', Category::class);

        $category = Category::create($request->validated());

        return $this->successResponse(
            new CategoryResource($category),
            'Category created successfully',
            201
        );
    }

    // Get single category
    public function show(Category $category)
    {
        return $this->successResponse(
            new CategoryResource($category),
            'Category fetched successfully'
        );
    }

    // Update category
    public function update(UpdateCategoryRequest $request, Category $category)
    {
        $this->authorize('update', $category);

        $category->update($request->validated());

        return $this->successResponse(
            new CategoryResource($category->fresh()),
            'Category updated successfully'
        );
    }

    // Delete category
    public function destroy(Category $category)
    {
        $this->authorize('delete', $category);

        $category->delete();

        return response()->noContent();
    }
}