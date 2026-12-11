<?php

namespace App\Http\Controllers\Backend;

use App\DataTables\ProductDataTable;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Interfaces\BrandRepositoryInterface;
use App\Interfaces\CategoryRepositoryInterface;
use App\Interfaces\SubCategoryRepositoryInterface;
use App\Interfaces\ChildCategoryRepositoryInterface;
use App\Interfaces\OrderProductRepositoryInterface;
use App\Interfaces\ProductImageGalleryRepositoryInterface;
use App\Interfaces\ProductRepositoryInterface;
use App\Interfaces\ProductVariantRepositoryInterface;
use App\Models\Product;
use Illuminate\Http\Request;
use App\Traits\ImageUploadTrait;
use Illuminate\Support\Facades\Auth;
use Str;

class ProductController extends Controller
{
    use ImageUploadTrait;

    /**
     * Display a listing of the resource.
     */
    public function index(ProductDataTable $dataTable)
    {
        return $dataTable->render('admin.product.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = app(CategoryRepositoryInterface::class)->getAll();
        $brands = app(BrandRepositoryInterface::class)->getAll();
        return view('admin.product.create', compact('categories', 'brands'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProductRequest $request)
    {
        $vendor = Auth::user()->vendor?->id;
        abort_if(! $vendor, 403, 'Vendor profile not found.');

        $imageInput = $request->hasFile('thumb_image') ? 'thumb_image' : 'image';
        $path = $this->uploadImage($request, $imageInput, 'uploads/products') ?? $this->uploadImage($request, 'image', 'uploads');
        $slug = Str::slug($request->name);
        $is_approved = 1;

        $data = array_merge(
            $request->validated(),
            ['slug' => $slug],
            ['thumb_image' => $path ?? $request->validated('thumb_image')],
            ['vendor_id' => $vendor],
            ['is_approved' => $is_approved]
        );

        try {
            app(ProductRepositoryInterface::class)->create($data);
        } catch (\Throwable $e) {
            if ($path) {
                $this->deleteImage($path);
            }

            throw $e;
        }

        toastr()->success('Product Added Successfully!');
        return redirect()->route('admin.products.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $product = app(ProductRepositoryInterface::class)->getById($id);
        $brands = app(BrandRepositoryInterface::class)->getAll();
        $categories = app(CategoryRepositoryInterface::class)->getAll();
        $subCategories = app(SubCategoryRepositoryInterface::class)->getSubCategoryByCategoryId($product->category_id);
        $childCategories = app(ChildCategoryRepositoryInterface::class)->getChildCategoryBySubCategoryId($product->sub_category_id);
        return view('admin.product.edit', compact('product', 'brands', 'categories', 'subCategories', 'childCategories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ProductUpdateRequest $request, string $id)
    {
        $product = app(ProductRepositoryInterface::class)->getById($id);
        $imageInput = $request->hasFile('thumb_image') ? 'thumb_image' : 'image';
        $path = $this->updateImage($request, $imageInput, 'uploads/products', $product->thumb_image) ?? $this->updateImage($request, 'image', 'uploads', $product->thumb_image);

        $data = collect($request->validated())
            ->except(['vendor_id', 'is_approved'])
            ->toArray();

        app(ProductRepositoryInterface::class)->update(
            array_merge($data, ['thumb_image' => !empty($path) ? $path : $product->thumb_image]),
            $id
        );

        toastr()->success('Product Update Successfully!');
        return redirect()->route('admin.products.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $product = app(ProductRepositoryInterface::class)->getById($id);

        if (! $this->deleteProductResources($product)) {
            return response(['status' => 'error', 'message' => "This product have orders can't delete it."]);
        }

        return response(['status' => 'success', 'message' => 'Product deleted successfully!']);
    }

    /**
     * Remove multiple products from storage.
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $productRepository = app(ProductRepositoryInterface::class);
        $deletedCount = 0;
        $skippedCount = 0;

        foreach ($validated['ids'] as $id) {
            $product = Product::find($id);

            if (! $product) {
                continue;
            }

            if ($this->deleteProductResources($product, $productRepository)) {
                $deletedCount++;
            } else {
                $skippedCount++;
            }
        }

        if ($deletedCount === 0 && $skippedCount > 0) {
            return response([
                'status' => 'error',
                'message' => "Selected product(s) have orders and can't be deleted.",
            ]);
        }

        if ($deletedCount === 0) {
            return response([
                'status' => 'error',
                'message' => 'No matching products found to delete.',
            ]);
        }

        $message = $skippedCount > 0
            ? "{$deletedCount} product(s) deleted. {$skippedCount} product(s) skipped because they have orders."
            : "{$deletedCount} product(s) deleted successfully!";

        return response(['status' => 'success', 'message' => $message]);
    }

    /**
     * Delete a product and its associated images and variants unless it has orders.
     */
    protected function deleteProductResources(Product $product, ?ProductRepositoryInterface $productRepository = null): bool
    {
        if (app(OrderProductRepositoryInterface::class)->getByProductId($product->id)->count() > 0) {
            return false;
        }

        if (! empty($product->thumb_image)) {
            $this->deleteImage($product->thumb_image);
        }

        $galleryImages = app(ProductImageGalleryRepositoryInterface::class)->getAllGaleryByProductId($product->id);

        foreach ($galleryImages as $image) {
            if (! empty($image->image)) {
                $this->deleteImage($image->image);
            }
        }

        $variants = app(ProductVariantRepositoryInterface::class)->getProductVariantsByProduct($product->id);

        foreach ($variants as $variant) {
            $variant->productVariantItems()->delete();
            $variant->delete();
        }

        ($productRepository ?? app(ProductRepositoryInterface::class))->delete($product->id);

        return true;
    }

    /**
     * Update status of products.
     */
    public function updateStatus(Request $request)
    {
        $status = ($request->status === 'false' || $request->status === false || $request->status == 0) ? 0 : 1;
        $data = ['status' => $status];
        app(ProductRepositoryInterface::class)->updateStatus($data, $request->id);
        return response(['status' => 'success', 'message' => 'Status updated successfully']);
    }

    public function changeStatus(Request $request)
    {
        return $this->updateStatus($request);
    }

    public function getSubCategories(Request $request)
    {
        $subCategories = app(SubCategoryRepositoryInterface::class)->getSubCategoryByCategoryId($request->id);
        return $subCategories;
    }

    public function getChildCategories(Request $request)
    {
        $childCategories = app(ChildCategoryRepositoryInterface::class)->getChildCategoryBySubCategoryId($request->id);
        return $childCategories;
    }
}
