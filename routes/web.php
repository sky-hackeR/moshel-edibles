<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Route::get('/', [App\Http\Controllers\Staff\Auth\LoginController::class, 'showLoginForm'])->name('login');

// Route::get('/', function () {
//     return view('welcome');
// });



    // =====================================================
    // STOREFRONT
    // =====================================================
    Route::get('/', [App\Http\Controllers\Store\PageController::class, 'index'])->name('store.welcome');
    Route::get('/products', [App\Http\Controllers\Store\PageController::class, 'products'])->name('store.products');
    Route::get('/products/{slug}', [App\Http\Controllers\Store\PageController::class, 'productDetails'])->name('store.productDetails');
    Route::get('/about', [App\Http\Controllers\Store\PageController::class, 'about'])->name('store.about');
    Route::get('/contact', [App\Http\Controllers\Store\ContactController::class, 'contact'])->name('store.contact');
    Route::post('/contact', [App\Http\Controllers\Store\ContactController::class, 'submit'])->name('store.contact.submit');
    Route::get('/cart', [App\Http\Controllers\Store\CartController::class, 'index'])->name('store.cart');
    Route::post('/cart', [App\Http\Controllers\Store\CartController::class, 'add'])->name('store.cart.add');
    Route::patch('/cart', [App\Http\Controllers\Store\CartController::class, 'update'])->name('store.cart.update');
    Route::delete('/cart/{product:slug}', [App\Http\Controllers\Store\CartController::class, 'remove'])->name('store.cart.remove');
    Route::get('/paystack/callback', [App\Http\Controllers\Store\CheckoutController::class, 'callback'])->name('store.checkout.callback');
    Route::post('/paystack/webhook', [App\Http\Controllers\Store\CheckoutController::class, 'webhook'])->name('store.checkout.webhook');
    Route::get('/checkout', [App\Http\Controllers\Store\CheckoutController::class, 'index'])->name('store.checkout');


    // =====================================================
    // CUSTOMER AUTHENTICATION
    // =====================================================
    // Login
    Route::get('/login', [App\Http\Controllers\Customer\Auth\LoginController::class, 'showLoginForm'])->name('customer.login');
    Route::post('/login', [App\Http\Controllers\Customer\Auth\LoginController::class, 'login'])->name('customer.login.submit');
    // Registration
    Route::get('/register', [App\Http\Controllers\Customer\Auth\RegisterController::class, 'showRegistrationForm'])->name('customer.register');
    Route::post('/register', [App\Http\Controllers\Customer\Auth\RegisterController::class, 'register'])->name('customer.register.submit');
    // Logout
    Route::post('/logout', [App\Http\Controllers\Customer\Auth\LoginController::class, 'logout'])->name('customer.logout');
    // Password Reset
    Route::post('/password/email', [App\Http\Controllers\Customer\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])->name('customer.password.email');
    Route::post('/password/reset', [App\Http\Controllers\Customer\Auth\ResetPasswordController::class, 'reset'])->name('customer.password.reset');
    Route::get('/password/reset', [App\Http\Controllers\Customer\Auth\ForgotPasswordController::class, 'showLinkRequestForm'])->name('customer.password.request');
    Route::get('/password/reset/{token}', [App\Http\Controllers\Customer\Auth\ResetPasswordController::class, 'showResetForm'])->name('customer.password.reset.form');
    Route::post('/email/verification-notification', [App\Http\Controllers\Customer\Auth\VerificationController::class, 'resend'])->middleware('throttle:6,1')->name('customer.verification.resend');
    Route::get('/email/verify/{customer}/{hash}', [App\Http\Controllers\Customer\Auth\VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('customer.verification.verify');


    // =====================================================
    // CUSTOMER-ONLY / AUTHENTICATED STOREFRONT
    // =====================================================

    Route::middleware('auth:customer')->group(function () {

        Route::get('/account', [App\Http\Controllers\Customer\AccountController::class,'index'])->name('customer.account');
        Route::get('/account/orders/{sale:reference_no}', [App\Http\Controllers\Customer\AccountController::class, 'showOrder'])->name('customer.account.orders.show');
        Route::post('/account/orders/{sale:reference_no}/requery', [App\Http\Controllers\Store\CheckoutController::class, 'requery'])->name('customer.account.orders.requery');
        Route::get('/account/profile', [App\Http\Controllers\Customer\AccountController::class,'profile'])->name('customer.account.profile');
        Route::put('/account/profile', [App\Http\Controllers\Customer\AccountController::class,'updateProfile'])->name('customer.account.profile.update');
        Route::get('/account/addresses', [App\Http\Controllers\Customer\AccountController::class,'addresses'])->name('customer.account.addresses');
        Route::post('/checkout', [App\Http\Controllers\Store\CheckoutController::class, 'initialize'])->name('store.checkout.initialize');
        Route::get('/checkout/success/{reference}', [App\Http\Controllers\Store\CheckoutController::class, 'success'])->name('store.checkout.success');
        Route::get('/checkout/failed/{reference}', [App\Http\Controllers\Store\CheckoutController::class, 'failed'])->name('store.checkout.failed');
    });





Route::group(['prefix' => 'admin'], function () {
  Route::get('/', [App\Http\Controllers\Admin\Auth\LoginController::class, 'showLoginForm'])->name('admin.login');
  Route::get('/login', [App\Http\Controllers\Admin\Auth\LoginController::class, 'showLoginForm'])->name('login');
  Route::post('/login', [App\Http\Controllers\Admin\Auth\LoginController::class, 'login']);
  Route::post('/logout', [App\Http\Controllers\Admin\Auth\LoginController::class, 'logout'])->name('logout');

  // Route::get('/register', [App\Http\Controllers\Admin\Auth\RegisterController::class, 'showRegistrationForm'])->name('register');
  // Route::post('/register', [App\Http\Controllers\Admin\Auth\RegisterController::class, 'register']);

  Route::post('/password/email', [App\Http\Controllers\Admin\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.request');
  Route::post('/password/reset', [App\Http\Controllers\Admin\Auth\ResetPasswordController::class, 'reset'])->name('password.email');
  Route::get('/password/reset', [App\Http\Controllers\Admin\Auth\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.reset');
  Route::get('/password/reset/{token}', [App\Http\Controllers\Admin\Auth\ResetPasswordController::class, 'showResetForm']);

  Route::post('/updateSiteInfo', [App\Http\Controllers\Admin\ERP\AdminController::class, 'updateSiteInfo'])->name('updateSiteInfo')->middleware(['auth:admin']);

  Route::get('/profile', [App\Http\Controllers\Admin\ERP\AdminController::class, 'profile'])->name('profile')->middleware(['auth:admin']);
  Route::post('/updateProfile', [App\Http\Controllers\Admin\ERP\AdminController::class, 'updateProfile'])->name('updateProfile')->middleware(['auth:admin']);
  Route::post('/updatePassword', [App\Http\Controllers\Admin\ERP\AdminController::class, 'updatePassword'])->name('updatePassword')->middleware(['auth:admin']);

  Route::get('/home', [App\Http\Controllers\Admin\ERP\AdminController::class, 'index'])->name('home')->middleware(['auth:admin']);
  Route::get('/send-report', [App\Http\Controllers\Admin\ERP\AdminController::class, 'sendDailyReport'])->name('send.report')->middleware(['auth:admin']);
  Route::get('/siteSettings', [App\Http\Controllers\Admin\ERP\AdminController::class, 'siteSettings'])->name('siteSettings')->middleware(['auth:admin']);

  Route::get('/unitManagement', [App\Http\Controllers\Admin\ERP\UnitController::class, 'unitManagement'])->name('unitManagement')->middleware(['auth:admin,staff', 'admin.or.staff.permission:units.manage']);
  Route::post('/newUnit', [App\Http\Controllers\Admin\ERP\UnitController::class, 'newUnit'])->name('newUnit')->middleware(['auth:admin,staff', 'admin.or.staff.permission:units.manage']);
  Route::post('/updateUnit', [App\Http\Controllers\Admin\ERP\UnitController::class, 'updateUnit'])->name('updateUnit')->middleware(['auth:admin,staff', 'admin.or.staff.permission:units.manage']);
  Route::post('/deleteUnit', [App\Http\Controllers\Admin\ERP\UnitController::class, 'deleteUnit'])->name('deleteUnit')->middleware(['auth:admin,staff', 'admin.or.staff.permission:units.manage']);

  Route::get('/ingredients', [App\Http\Controllers\Admin\ERP\IngredientController::class, 'ingredients'])->name('ingredients')->middleware(['auth:admin,staff', 'admin.or.staff.permission:ingredients.manage']);
  Route::post('/newIngredient', [App\Http\Controllers\Admin\ERP\IngredientController::class, 'newIngredient'])->name('newIngredient')->middleware(['auth:admin,staff', 'admin.or.staff.permission:ingredients.manage']);
  Route::post('/updateIngredient', [App\Http\Controllers\Admin\ERP\IngredientController::class, 'updateIngredient'])->name('updateIngredient')->middleware(['auth:admin,staff', 'admin.or.staff.permission:ingredients.manage']);
  Route::post('/deleteIngredient', [App\Http\Controllers\Admin\ERP\IngredientController::class, 'deleteIngredient'])->name('deleteIngredient')->middleware(['auth:admin,staff', 'admin.or.staff.permission:ingredients.manage']);

  // Ingredient Stock Control - Sensitive Danger Zone (Admin Only)
  Route::get('/ingredients/stock', [App\Http\Controllers\Admin\ERP\IngredientStockDangerController::class, 'index'])->name('admin.ingredients.stock')->middleware(['auth:admin']);
  Route::post('/ingredients/clear-stock', [App\Http\Controllers\Admin\ERP\IngredientStockDangerController::class, 'clearIngredientStock'])->name('admin.ingredients.clearStock')->middleware(['auth:admin']);
  Route::post('/ingredients/clear-all-stock', [App\Http\Controllers\Admin\ERP\IngredientStockDangerController::class, 'clearAllStock'])->name('admin.ingredients.clearAllStock')->middleware(['auth:admin']);

  Route::get('/inventory',[App\Http\Controllers\Admin\ERP\StockController::class, 'inventory'])->name('inventory')->middleware(['auth:admin']);

  Route::get('/stockIn',[App\Http\Controllers\Admin\ERP\StockController::class, 'stockIn'])->name('stockIn')->middleware(['auth:admin,staff', 'admin.or.staff.permission:stock-in.view']);
  Route::post('/newStockIn',[App\Http\Controllers\Admin\ERP\StockController::class, 'newStockIn'])->name('newStockIn')->middleware(['auth:admin,staff', 'admin.or.staff.permission:stock-in.create']);

  Route::get('/products', [App\Http\Controllers\Admin\ERP\ProductController::class, 'products'])->name('products')->middleware(['auth:admin,staff', 'admin.or.staff.permission:products.manage']);
  Route::post('/newProduct', [App\Http\Controllers\Admin\ERP\ProductController::class, 'newProduct'])->name('newProduct')->middleware(['auth:admin,staff', 'admin.or.staff.permission:products.manage']);
  Route::post('/updateProduct', [App\Http\Controllers\Admin\ERP\ProductController::class, 'updateProduct'])->name('updateProduct')->middleware(['auth:admin,staff', 'admin.or.staff.permission:products.manage']);
  Route::post('/deleteProduct', [App\Http\Controllers\Admin\ERP\ProductController::class, 'deleteProduct'])->name('deleteProduct')->middleware(['auth:admin,staff', 'admin.or.staff.permission:products.manage']);

  // Product Stock Control - Sensitive Danger Zone (Admin Only)
  Route::get('/products/stock', [App\Http\Controllers\Admin\ERP\ProductStockDangerController::class, 'index'])->name('admin.products.stock')->middleware(['auth:admin']);
  Route::post('/products/clear-stock', [App\Http\Controllers\Admin\ERP\ProductStockDangerController::class, 'clearProductStock'])->name('admin.products.clearStock')->middleware(['auth:admin']);
  Route::post('/products/clear-all-stock', [App\Http\Controllers\Admin\ERP\ProductStockDangerController::class, 'clearAllStock'])->name('admin.products.clearAllStock')->middleware(['auth:admin']);

  Route::get('/recipes', [App\Http\Controllers\Admin\ERP\RecipeController::class, 'recipes'])->name('recipes')->middleware(['auth:admin,staff', 'admin.or.staff.permission:recipes.manage']);
  Route::post('/newRecipe', [App\Http\Controllers\Admin\ERP\RecipeController::class, 'newRecipe'])->name('newRecipe')->middleware(['auth:admin,staff', 'admin.or.staff.permission:recipes.manage']);
  Route::post('/updateRecipe', [App\Http\Controllers\Admin\ERP\RecipeController::class, 'updateRecipe'])->name('updateRecipe')->middleware(['auth:admin,staff', 'admin.or.staff.permission:recipes.manage']);
  Route::post('/deleteRecipe', [App\Http\Controllers\Admin\ERP\RecipeController::class, 'deleteRecipe'])->name('deleteRecipe')->middleware(['auth:admin,staff', 'admin.or.staff.permission:recipes.manage']);

  Route::get('/production/inventory-status', [App\Http\Controllers\Admin\ERP\ProductionController::class, 'liveInventoryStatus'])->name('admin.production.inventoryStatus')->middleware(['auth:admin']);
  Route::get('/production', [App\Http\Controllers\Admin\ERP\ProductionController::class, 'production'])->name('production')->middleware(['auth:admin']);
  Route::post('/produce', [App\Http\Controllers\Admin\ERP\ProductionController::class, 'recordProduction'])->name('produce')->middleware(['auth:admin']);
  Route::get('/productionHistory', [App\Http\Controllers\Admin\ERP\ProductionController::class, 'productionHistory'])->name('productionHistory')->middleware(['auth:admin']);

  Route::get('/pos', [App\Http\Controllers\Admin\ERP\POSController::class, 'pos'])->name('pos')->middleware(['auth:admin']);
  Route::post('/processSale', [App\Http\Controllers\Admin\ERP\POSController::class, 'processSale'])->name('processSale')->middleware(['auth:admin']);
  Route::get('/salesHistory', [App\Http\Controllers\Admin\ERP\POSController::class, 'salesHistory'])->name('salesHistory')->middleware(['auth:admin']);
  Route::post('/sales/void', [App\Http\Controllers\Admin\ERP\POSController::class, 'voidSale'])->name('sales.void')->middleware(['auth:admin']);
  Route::get('/sales/details/{reference}', [App\Http\Controllers\Admin\ERP\POSController::class, 'getSaleDetails'])->name('sales.details')->middleware(['auth:admin']);
  
  Route::get('/adminList', [App\Http\Controllers\Admin\ERP\AdminController::class, 'adminList'])->name('admins')->middleware(['auth:admin']);
  Route::post('/newAdmin', [App\Http\Controllers\Admin\ERP\AdminController::class, 'newAdmin'])->name('newAdmin')->middleware(['auth:admin']);
  Route::post('/deleteAdmin', [App\Http\Controllers\Admin\ERP\AdminController::class, 'deleteAdmin'])->name('deleteAdmin')->middleware(['auth:admin']);

  Route::get('/staffList', [App\Http\Controllers\Admin\ERP\AdminController::class, 'staffList'])->name('staffs')->middleware(['auth:admin']);
  Route::post('/newStaff', [App\Http\Controllers\Admin\ERP\AdminController::class, 'newStaff'])->name('newStaff')->middleware(['auth:admin']);
  Route::post('/staff/{staff}/access', [App\Http\Controllers\Admin\ERP\AdminController::class, 'updateStaffAccess'])->name('staff.access.update')->middleware(['auth:admin']);
  Route::post('/deleteStaff', [App\Http\Controllers\Admin\ERP\AdminController::class, 'deleteStaff'])->name('deleteStaff')->middleware(['auth:admin']);

  Route::get('/customers', [App\Http\Controllers\Admin\ERP\AdminController::class, 'customers'])->name('customers')->middleware(['auth:admin,staff', 'admin.or.staff.permission:customers.manage']);
  Route::get('/customers/{customer}/orders', [App\Http\Controllers\Admin\ERP\AdminController::class, 'customerOrders'])->name('customers.orders')->middleware(['auth:admin,staff', 'admin.or.staff.permission:customers.manage']);
  Route::post('/deleteCustomer', [App\Http\Controllers\Admin\ERP\AdminController::class, 'deleteCustomer'])->name('deleteCustomer')->middleware(['auth:admin,staff', 'admin.or.staff.permission:customers.manage']);

  // Audit Log & Activity Sessions
  Route::get('/audit-logs', [App\Http\Controllers\Admin\ERP\AuditLogController::class, 'index'])->name('admin.auditLogs.index')->middleware(['auth:admin']);
  Route::get('/audit-logs/session/{auditSession}', [App\Http\Controllers\Admin\ERP\AuditLogController::class, 'show'])->name('admin.auditLogs.show')->middleware(['auth:admin']);
  Route::get('/audit-logs/item/{auditLog}', [App\Http\Controllers\Admin\ERP\AuditLogController::class, 'logDetails'])->name('admin.auditLogs.details')->middleware(['auth:admin']);

  Route::get('/approval-requests', [App\Http\Controllers\Admin\ERP\ApprovalRequestController::class, 'index'])->name('admin.approval-requests.index')->middleware(['auth:admin']);
  Route::post('/approval-requests/{approvalRequest}/approve', [App\Http\Controllers\Admin\ERP\ApprovalRequestController::class, 'approve'])->name('admin.approval-requests.approve')->middleware(['auth:admin']);
  Route::post('/approval-requests/{approvalRequest}/reject', [App\Http\Controllers\Admin\ERP\ApprovalRequestController::class, 'reject'])->name('admin.approval-requests.reject')->middleware(['auth:admin']);

  Route::get('/openingStock', [App\Http\Controllers\Admin\ERP\OpeningStockController::class, 'openingStock'])->name('openingStock')->middleware(['auth:admin,staff', 'admin.or.staff.permission:opening-stock.view']);
  Route::post('/addProductOpeningStock', [App\Http\Controllers\Admin\ERP\OpeningStockController::class, 'addProductStock'])->name('addProductOpeningStock')->middleware(['auth:admin,staff', 'admin.or.staff.permission:opening-stock.create']);
  Route::post('/addIngredientOpeningStock', [App\Http\Controllers\Admin\ERP\OpeningStockController::class, 'addIngredientStock'])->name('addIngredientOpeningStock')->middleware(['auth:admin,staff', 'admin.or.staff.permission:opening-stock.create']);

  Route::get('/store', [App\Http\Controllers\Admin\Store\StoreController::class, 'home'])->name('home')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::post('/store/products/{product:slug}/add', [App\Http\Controllers\Admin\Store\StoreController::class,'addProduct'])->name('store.product.add')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::get('/store/products/{product:slug}/edit', [App\Http\Controllers\Admin\Store\StoreController::class,'editProduct'])->name('store.product.edit')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::put('/store/products/{product:slug}/update', [App\Http\Controllers\Admin\Store\StoreController::class,'updateProduct'])->name('store.product.update')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::patch('/store/products/{product:slug}/status', [App\Http\Controllers\Admin\Store\StoreController::class,'updateStatus'])->name('store.product.status')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::post('/store/products/{product:slug}/images/add', [App\Http\Controllers\Admin\Store\StoreController::class,'addImage'])->name('store.product.image.add')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::patch('/store/products/{product:slug}/images/{image:uuid}/primary', [App\Http\Controllers\Admin\Store\StoreController::class,'setPrimaryImage'])->name('store.product.image.primary')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);
  Route::delete('/store/products/{product:slug}/images/{image:uuid}/delete', [App\Http\Controllers\Admin\Store\StoreController::class,'deleteImage'])->name('store.product.image.delete')->middleware(['auth:admin,staff', 'admin.or.staff.permission:storefront.manage']);

  // =====================================================
  // EXCEL MULTI-SHEET BULK OPERATIONS
  // =====================================================
  Route::prefix('excel')->name('admin.excel.')->middleware(['auth:admin,staff'])->group(function () {
      // Ingredients
      Route::get('/ingredients/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadIngredients'])->name('ingredients.download')->middleware('admin.or.staff.permission:bulk.ingredients.download');
      Route::post('/ingredients/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadIngredients'])->name('ingredients.upload')->middleware('admin.or.staff.permission:bulk.ingredients.upload');

      // Products
      Route::get('/products/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadProducts'])->name('products.download')->middleware('admin.or.staff.permission:bulk.products.download');
      Route::post('/products/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadProducts'])->name('products.upload')->middleware('admin.or.staff.permission:bulk.products.upload');

      // Stock In
      Route::get('/stock-in/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadStockIn'])->name('stockIn.download')->middleware('admin.or.staff.permission:bulk.stock-in.download');
      Route::post('/stock-in/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadStockIn'])->name('stockIn.upload')->middleware('admin.or.staff.permission:bulk.stock-in.upload');

      // Recipes
      Route::get('/recipes/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadRecipes'])->name('recipes.download')->middleware('admin.or.staff.permission:bulk.recipes.download');
      Route::post('/recipes/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadRecipes'])->name('recipes.upload')->middleware('admin.or.staff.permission:bulk.recipes.upload');

      // Opening Stock / Physical Reconciliation
      Route::get('/opening-stock/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadOpeningStock'])->name('openingStock.download')->middleware('admin.or.staff.permission:bulk.opening-stock.download');
      Route::post('/opening-stock/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadOpeningStock'])->name('openingStock.upload')->middleware('admin.or.staff.permission:bulk.opening-stock.upload');

      // Sales Analytics
      Route::get('/sales-analytics/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadSalesAnalytics'])->name('salesAnalytics.download')->middleware('admin.or.staff.permission:reports.sales.export');

      // Customers
      Route::get('/customers/download', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'downloadCustomers'])->name('customers.download')->middleware('admin.or.staff.permission:bulk.customers.download');
      Route::post('/customers/upload', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'uploadCustomers'])->name('customers.upload')->middleware('admin.or.staff.permission:bulk.customers.upload');

      // Staged Dry-Run Preview & Confirmation Gate
      Route::get('/preview/{token}', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'preview'])->name('preview');
      Route::post('/preview/{token}/row', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'updateRow'])->name('preview.updateRow');
      Route::post('/commit/{token}', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'commit'])->name('commit');
      Route::post('/cancel/{token}', [App\Http\Controllers\Admin\ERP\ExcelBulkController::class, 'cancel'])->name('cancel');
  });
});

Route::group(['prefix' => 'staff'], function () {
  Route::get('/', [App\Http\Controllers\Staff\Auth\LoginController::class, 'showLoginForm'])->name('staff.login');
  Route::get('/login', [App\Http\Controllers\Staff\Auth\LoginController::class, 'showLoginForm'])->name('login');
  Route::post('/login', [App\Http\Controllers\Staff\Auth\LoginController::class, 'login']);
  Route::post('/logout', [App\Http\Controllers\Staff\Auth\LoginController::class, 'logout'])->name('logout');

  // Route::get('/register', [App\Http\Controllers\Staff\Auth\RegisterController::class, 'showRegistrationForm'])->name('register');
  // Route::post('/register', [App\Http\Controllers\Staff\Auth\RegisterController::class, 'register']);
  
  Route::post('/password/email', [App\Http\Controllers\Staff\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.request');
  Route::post('/password/reset', [App\Http\Controllers\Staff\Auth\ResetPasswordController::class, 'reset'])->name('password.email');
  Route::get('/password/reset', [App\Http\Controllers\Staff\Auth\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.reset');
  Route::get('/password/reset/{token}', [App\Http\Controllers\Staff\Auth\ResetPasswordController::class, 'showResetForm']);

  Route::get('/home', [App\Http\Controllers\Staff\StaffController::class, 'index'])->name('home')->middleware(['auth:staff', 'staff.permission:dashboard.view']);

  Route::get('/profile', [App\Http\Controllers\Staff\StaffController::class, 'profile'])->name('profile')->middleware(['auth:staff', 'staff.permission:profile.manage']);
  Route::post('/updateProfile', [App\Http\Controllers\Staff\StaffController::class, 'updateProfile'])->name('updateProfile')->middleware(['auth:staff', 'staff.permission:profile.manage']);
  Route::post('/updatePassword', [App\Http\Controllers\Staff\StaffController::class, 'updatePassword'])->name('updatePassword')->middleware(['auth:staff', 'staff.permission:profile.manage']);

  // Production already exposes ingredient availability in its workspace, so
  // polling must be available to every staff member allowed into that screen.
  Route::get('/production/inventory-status', [App\Http\Controllers\Staff\ProductionController::class, 'liveInventoryStatus'])->name('staff.production.inventoryStatus')->middleware(['auth:staff', 'staff.permission:production.view']);
  Route::get('/production', [App\Http\Controllers\Staff\ProductionController::class, 'production'])->name('production')->middleware(['auth:staff', 'staff.permission:production.view']);
  Route::post('/produce', [App\Http\Controllers\Staff\ProductionController::class, 'recordProduction'])->name('produce')->middleware(['auth:staff', 'staff.permission:production.create']);
  Route::get('/productionHistory', [App\Http\Controllers\Staff\ProductionController::class, 'productionHistory'])->name('productionHistory')->middleware(['auth:staff', 'staff.permission:production.history.own|production.history.team|production.history.all']);

  Route::get('/inventory',[App\Http\Controllers\Staff\InventoryController::class, 'inventory'])->name('inventory')->middleware(['auth:staff', 'staff.permission:inventory.view']);

  Route::get('/bulk-operations', [App\Http\Controllers\Staff\BulkOperationsController::class, 'index'])->name('bulk.operations.index')->middleware(['auth:staff', 'staff.permission:bulk.ingredients.download|bulk.ingredients.upload|bulk.products.download|bulk.products.upload|bulk.recipes.download|bulk.recipes.upload|bulk.stock-in.download|bulk.stock-in.upload|bulk.customers.download|bulk.customers.upload|bulk.opening-stock.download|bulk.opening-stock.upload']);

  Route::get('/pos', [App\Http\Controllers\Staff\POSController::class, 'pos'])->name('pos')->middleware(['auth:staff', 'staff.permission:pos.access']);
  Route::post('/processSale', [App\Http\Controllers\Staff\POSController::class, 'processSale'])->name('processSale')->middleware(['auth:staff', 'staff.permission:sales.create']);
  Route::get('/salesHistory', [App\Http\Controllers\Staff\POSController::class, 'salesHistory'])->name('salesHistory')->middleware(['auth:staff', 'staff.permission:sales.view.own|sales.view.team|sales.view.all']);
  Route::get('/sales/details/{reference}', [App\Http\Controllers\Staff\POSController::class, 'getSaleDetails'])->name('sales.details')->middleware(['auth:staff', 'staff.permission:sales.receipt.own|sales.receipt.all']);
  Route::get('/approval-requests', [App\Http\Controllers\Staff\ApprovalRequestController::class, 'index'])->name('approval-requests.index')->middleware(['auth:staff', 'staff.permission:sales.void.request|inventory.stock-clear.request']);
  Route::post('/approval-requests/sales-void', [App\Http\Controllers\Staff\ApprovalRequestController::class, 'requestSaleVoid'])->name('approval-requests.sales-void')->middleware(['auth:staff', 'staff.permission:sales.void.request']);
  Route::post('/approval-requests/stock-clear', [App\Http\Controllers\Staff\ApprovalRequestController::class, 'requestStockClear'])->name('approval-requests.stock-clear')->middleware(['auth:staff', 'staff.permission:inventory.stock-clear.request']);
});
