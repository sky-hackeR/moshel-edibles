<?php

namespace App\Http\Controllers\Admin\ERP;


use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

// Mailables
use App\Mail\Product\PriceUpdated;
use App\Mail\Product\DeletionAttempt as ProductDeletionMail;

use App\Services\UnitConversion\UnitConverter;
use App\Models\SiteInfo as Setting;
use App\Models\Admin;
use App\Models\Staff;
use App\Models\Unit;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionItem;
use App\Support\SalesUnit;

use SweetAlert;
use Alert;
use Log;
use Carbon\Carbon;

class ProductController extends Controller
{
    public function products(){
        $products = Product::with(['recipe', 'storeProduct'])->latest('created_at')->latest('id')->get();
        return view('admin.erp.products.index', [
            'products' => $products,
        ]);
    }

    public function newProduct(Request $request){
        if (trim((string) $request->input('sales_unit')) !== '') {
            $request->merge(['sales_unit' => SalesUnit::singular($request->input('sales_unit'))]);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:products,name',
            'sales_unit' => 'required|string|max:20',
            'selling_price' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back()->withInput();
        }

        Product::create([
            'name'          => $request->name,
            'slug'          => Str::slug($request->name),
            'sales_unit'    => $request->sales_unit,
            'selling_price' => $request->selling_price,
            'is_active'     => $request->has('is_active'),
            'stock_on_hand' => 0,
        ]);

        alert()->success('Success', 'Product added successfully')->persistent('Close');
        return redirect()->back();
    }

    public function updateProduct(Request $request){
        $product = Product::findOrFail($request->product_id);
        $oldPrice = $product->selling_price;
        if (trim((string) $request->input('sales_unit')) !== '') {
            $request->merge(['sales_unit' => SalesUnit::singular($request->input('sales_unit'))]);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:products,name,' . $product->id,
            'sales_unit' => 'required|string|max:20',
            'selling_price' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back()->withInput();
        }

        $product->update([
            'name'          => $request->name,
            'slug'          => Str::slug($request->name),
            'sales_unit'    => $request->sales_unit,
            'selling_price' => $request->selling_price,
            'is_active'     => $request->has('is_active'),
        ]);

        // Notify if price changed
        if ($oldPrice != $request->selling_price) {
            try {
                $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
                if (!empty($adminEmails)) {
                    $mailable = new PriceUpdated($product, $oldPrice, Auth::user());
                    $primary = array_shift($adminEmails);
                    $mail = Mail::to($primary);
                    if (!empty($adminEmails)) {
                        $mail->bcc($adminEmails);
                    }
                    $mail->send($mailable);
                }
            } catch (\Throwable $e) {
                Log::error("Price update mail failed: " . $e->getMessage());
            }
        }

        alert()->success('Updated', 'Product updated successfully')->persistent('Close');
        return redirect()->back();
    }

    public function deleteProduct(Request $request){
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back();
        }

        $product = Product::findOrFail($request->product_id);

        if ($product->recipe) {
            $reason = "Product has a recipe attached.";
            $this->sendSecurityAlert($product, Auth::user(), $reason);

            alert()->error('Forbidden', $reason)->persistent('Close');
            return redirect()->back();
        }

        $product->delete();
        alert()->success('Deleted', 'Product deleted successfully')->persistent('Close');
        return redirect()->back();
    }

    private function sendSecurityAlert($product, $user, $reason) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (!empty($adminEmails)) {
                $mailable = new ProductDeletionMail($product, $user, $reason);
                $primary = array_shift($adminEmails);
                $mail = Mail::to($primary);
                if (!empty($adminEmails)) {
                    $mail->bcc($adminEmails);
                }
                $mail->send($mailable);
            }
        } catch (\Throwable $e) {
            Log::error("Security Alert Mail failed: " . $e->getMessage());
        }
    }
}
