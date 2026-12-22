<?php

namespace App\Http\Controllers\Admin\ERP;


use Illuminate\Http\Request;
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

// Import New Inventory Mailables
use App\Mail\Inventory\IngredientCreated;
use App\Mail\Inventory\DeletionAttempt;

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

use SweetAlert;
use Alert;
use Log;
use Carbon\Carbon;

class IngredientController extends Controller
{
    public function ingredients(){
        $ingredients = Ingredient::with(['baseUnit', 'inventory', 'recipeItems'])->get();
        $units = Unit::active()->whereColumn('symbol', 'base_unit')->get();

        return view('admin.erp.ingredients.index', [
            'ingredients' => $ingredients,
            'units' => $units,
        ]);
    }

    public function newIngredient(Request $request){
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:ingredients,name',
            'base_unit_id' => 'required|exists:units,id',
            'reorder_level' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            alert()
                ->error('Validation Error', $validator->messages()->first())
                ->persistent('Close');

            return redirect()->back()->withInput();
        }

        $ingredient = Ingredient::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
            'base_unit_id' => $request->base_unit_id,
            'reorder_level' => $request->input('reorder_level'),
            'is_active' => $request->has('is_active'),
        ]);

        Inventory::create([
            'ingredient_id' => $ingredient->id,
            'quantity' => 0,
            'average_cost' => 0,
        ]);

        // Notify Admins/Procurement about new ingredient in a single envelope
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (!empty($adminEmails)) {
                $mailable = new IngredientCreated($ingredient, Auth::user());
                $primary = array_shift($adminEmails);
                $mail = Mail::to($primary);
                if (!empty($adminEmails)) {
                    $mail->bcc($adminEmails);
                }
                $mail->send($mailable);
            }
        } catch (\Throwable $e) {
            Log::error("Ingredient Created Mail failed: " . $e->getMessage());
        }

        alert()
            ->success('Success', 'Ingredient added successfully and procurement notified')
            ->persistent('Close');

        return redirect()->back();
    }

    public function updateIngredient(Request $request){
        $ingredient = Ingredient::findOrFail($request->ingredient_id);

        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:ingredients,name,' . $ingredient->id,
            'base_unit_id' => 'required|exists:units,id',
            'reorder_level' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back()->withInput();
        }

        $ingredient->update([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
            'base_unit_id' => $request->base_unit_id,
            'reorder_level' => $request->input('reorder_level'),
            'is_active' => $request->has('is_active'),
        ]);

        alert()->success('Updated', 'Ingredient updated successfully')->persistent('Close');
        return redirect()->back();
    }

    public function deleteIngredient(Request $request){
        $validator = Validator::make($request->all(), [
            'ingredient_id' => 'required|exists:ingredients,id',
        ]);

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back();
        }

        $ingredient = Ingredient::findOrFail($request->ingredient_id);
        $user = Auth::user();

        // Safety check 1: Active Inventory Stock (> 0)
        if ($ingredient->inventory()->where('quantity', '>', 0)->exists()) {
            $reason = 'Ingredient has active inventory stock.';
            
            $this->sendDeletionAlert($ingredient, $user, $reason);

            alert()->error('Forbidden', 'Ingredient has active stock in inventory and cannot be deleted')->persistent('Close');
            return redirect()->back();
        }

        // Safety check 2: Recipe Dependencies
        if ($ingredient->recipeItems()->exists()) {
            $reason = 'Ingredient is currently used in one or more recipes.';

            $this->sendDeletionAlert($ingredient, $user, $reason);

            alert()->error('Forbidden', 'Ingredient is used in recipes and cannot be deleted')->persistent('Close');
            return redirect()->back();
        }

        // Clean up any 0-quantity initialized inventory row before soft-deleting
        $ingredient->inventory()->where('quantity', '<=', 0)->delete();
        $ingredient->delete();

        alert()->success('Deleted', 'Ingredient deleted successfully')->persistent('Close');
        return redirect()->back();
    }

    /**
     * Helper to handle deletion security alerts
     */
    private function sendDeletionAlert($ingredient, $user, $reason) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (!empty($adminEmails)) {
                $mailable = new DeletionAttempt($ingredient, $user, $reason);
                $primary = array_shift($adminEmails);
                $mail = Mail::to($primary);
                if (!empty($adminEmails)) {
                    $mail->bcc($adminEmails);
                }
                $mail->send($mailable);
            }
        } catch (\Throwable $e) {
            Log::error("Deletion Alert Mail failed: " . $e->getMessage());
        }
    }
}