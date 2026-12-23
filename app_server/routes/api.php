<?php

use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientFileController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\SubCategoryController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/
Route::middleware(['auth:api', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Every signed-in user may edit their own profile. UserController checks who may edit others.
    Route::put('users/{id}', [UserController::class, 'update'])->whereNumber('id');
    Route::post('users/picture', [UserController::class, 'createUserPicture']);

    // User management: admin only
    Route::prefix('users')->group(function () {
        Route::get('', [UserController::class, 'index'])->middleware('permission:user list,api');
        Route::post('', [UserController::class, 'store'])->middleware('permission:add user,api');
        Route::post('assignRole', [UserController::class, 'assignRole'])->middleware('permission:update user role,api');
        Route::put('/softDelete/{id}', [UserController::class, 'softDelete'])->middleware('permission:delete user,api');
        Route::delete('/{id}', [UserController::class, 'destroy'])->middleware('permission:delete user,api');
    });

    Route::prefix('clients')->group(function () {
        Route::middleware('permission:client list,api')->group(function () {
            Route::get('', [ClientController::class, 'index']);
            Route::get('/{id}', [ClientController::class, 'show']);
        });
        Route::middleware('permission:create client,api')->group(function () {
            Route::post('', [ClientController::class, 'store']);
            Route::put('/{id}', [ClientController::class, 'update']);
        });
        Route::middleware('permission:delete client,api')->group(function () {
            Route::put('/softDelete/{id}', [ClientController::class, 'softDelete']);
            Route::delete('/{id}', [ClientController::class, 'destroy']);
        });
    });

    Route::prefix('clientFiles')->group(function () {
        Route::middleware('permission:clientFolder list,api')->group(function () {
            Route::get('', [ClientFileController::class, 'index']);
            Route::get('/download/files', [ClientFileController::class, 'filesDownload']);
            Route::get('/download/file/{clientFileId}/{fileId}', [ClientFileController::class, 'fileDownload']);
            Route::get('/download/{id}', [ClientFileController::class, 'download']);
        });
        Route::post('', [ClientFileController::class, 'store'])->middleware('permission:create clientFolder,api');
        Route::middleware('permission:update clientFolder,api')->group(function () {
            Route::put('/{id}', [ClientFileController::class, 'update']);
            Route::post('/upload', [ClientFileController::class, 'upload']);
            Route::post('/file/rename', [ClientFileController::class, 'rename']);
        });
        Route::middleware('permission:delete clientFolder,api')->group(function () {
            Route::put('/softDelete/{id}', [ClientFileController::class, 'softDelete']);
            Route::delete('/file/delete', [ClientFileController::class, 'deleteFile']);
            Route::delete('/{id}', [ClientFileController::class, 'delete'])->whereNumber('id');
        });
    });

    Route::prefix('stats')->group(function () {
        // Used by the dashboard and by the client file form
        Route::middleware('permission:view dashboard,api')->group(function () {
            Route::get('/communes', [StatsController::class, 'getCommunes']);
            Route::get('/trending', [StatsController::class, 'getTrendingCommune']);
            Route::get('/productsStats', [StatsController::class, 'getProductsStats']);
        });
        Route::middleware('permission:see statistics,api')->group(function () {
            Route::get('', [StatsController::class, 'index']);
            Route::get('/search/{id}', [StatsController::class, 'searchStats']);
            Route::get('/groups', [StatsController::class, 'trendingGroup']);
        });
    });

    // Shared by all staff
    Route::middleware('role:admin|sub-admin,api')->group(function () {
        Route::prefix('suppliers')->group(function () {
            Route::get('', [SupplierController::class, 'index']);
            Route::post('', [SupplierController::class, 'store']);
            Route::put('/{id}', [SupplierController::class, 'update']);
            Route::put('/softDelete/{id}', [SupplierController::class, 'softDelete']);
            Route::delete('/{id}', [SupplierController::class, 'destroy']);
        });

        Route::prefix('products')->group(function () {
            Route::get('', [ProductController::class, 'index']);
            Route::get('/{id}', [ProductController::class, 'show']);
            Route::post('', [ProductController::class, 'store']);
            Route::put('/{id}', [ProductController::class, 'update']);
            Route::put('/softDelete/{id}', [ProductController::class, 'softDelete']);
            Route::delete('/{id}', [ProductController::class, 'destroy']);
        });

        Route::prefix('categories')->group(function () {
            Route::get('', [CategoryController::class, 'index']);
            Route::post('', [CategoryController::class, 'store']);
            Route::put('/{id}', [CategoryController::class, 'update']);
            Route::delete('/{id}', [CategoryController::class, 'destroy']);
        });

        Route::prefix('subCategories')->group(function () {
            Route::get('', [SubCategoryController::class, 'index']);
            Route::post('', [SubCategoryController::class, 'store']);
            Route::put('/{id}', [SubCategoryController::class, 'update']);
            Route::delete('/{id}', [SubCategoryController::class, 'destroy']);
        });

        Route::prefix('mails')->group(function () {
            Route::get('/', [EmailController::class, 'index']);
            Route::post('/', [EmailController::class, 'sendMail']);
            Route::post('/delete', [EmailController::class, 'destroy']);
        });

        Route::get('archives', [ArchiveController::class, 'index']);
        Route::post('archives', [ArchiveController::class, 'restore']);
    });
});


// Auth
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::post('isConnected', [AuthController::class, 'isConnected']);
