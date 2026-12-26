<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Category\CategoryCommandService;
use App\Services\Category\CategoryQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// CONTROLLER danh mục: quyết định đi đâu – GET → CategoryQueryService | ghi → CategoryCommandService
class CategoryController extends Controller
{
    public function __construct(private CategoryQueryService $query, private CategoryCommandService $command) {}

    // GET /api/menu/categories – khách: danh mục đang hiện | nhân viên + ?include_hidden=1: tất cả
    public function index(Request $request): JsonResponse
    {
        return $this->sendSuccessResponse(CategoryResource::collection($this->query->list($this->showHidden($request))));
    }

    // POST /api/menu/categories – thêm danh mục (manager)
    public function store(CategoryRequest $request): JsonResponse
    {
        return $this->sendSuccessResponse(new CategoryResource($this->command->create($request->validated())), 201);
    }

    // PUT /api/menu/categories/{category} – sửa danh mục
    public function update(CategoryRequest $request, Category $category): JsonResponse
    {
        return $this->sendSuccessResponse(new CategoryResource($this->command->update($category, $request->validated())));
    }

    // PATCH /api/menu/categories/{category}/visibility – ẩn / hiện danh mục
    public function updateVisibility(CategoryRequest $request, Category $category): JsonResponse
    {
        return $this->sendSuccessResponse(new CategoryResource($this->command->setHidden($category, $request->boolean('hidden'))));
    }

    // POST /api/menu/categories/{category}/image – tải ảnh danh mục
    public function uploadImage(CategoryRequest $request, Category $category): JsonResponse
    {
        return $this->sendSuccessResponse(new CategoryResource($this->command->uploadImage($category, $request->file('image'))));
    }

    // DELETE /api/menu/categories/{category} – xóa danh mục (còn món → 409)
    public function destroy(Category $category): JsonResponse
    {
        $this->command->delete($category);

        return $this->sendSuccessResponse(null, 200, true, 'Đã xóa danh mục.');
    }
}
