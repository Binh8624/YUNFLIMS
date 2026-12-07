<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concession_products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->enum('category', ['food', 'drink', 'combo']);
            $table->text('description')->nullable();
            $table->string('image_path', 2048)->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'category']);
        });

        Schema::create('concession_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->enum('status', ['pending', 'paid', 'cancelled'])->default('pending');
            $table->enum('fulfillment_status', ['pending', 'ready', 'completed', 'cancelled'])
                ->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['booking_id', 'status']);
        });

        Schema::create('concession_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concession_order_id')
                ->constrained('concession_orders')
                ->restrictOnDelete();
            $table->foreignId('product_id')
                ->nullable()
                ->constrained('concession_products')
                ->nullOnDelete();
            $table->string('product_name', 150);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            $table->index(['concession_order_id', 'product_id']);
        });
    }

    public function down(): void
    {
        foreach (['concession_order_items', 'concession_orders', 'concession_products'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "Refusing to drop {$table}: it contains concession data."
                );
            }
        }

        Schema::dropIfExists('concession_order_items');
        Schema::dropIfExists('concession_orders');
        Schema::dropIfExists('concession_products');
    }
};
