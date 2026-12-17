<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('property_rental_booking_messages')) {
            Schema::create('property_rental_booking_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('sender_type', 20); // guest | host | admin
                $table->unsignedBigInteger('sender_user_id')->nullable();
                $table->unsignedBigInteger('sender_client_id')->nullable();
                $table->string('sender_name', 150)->nullable();
                $table->text('body');
                $table->json('meta')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['booking_id', 'created_at'], 'prb_messages_booking_created_idx');
                $table->index(['booking_id', 'sender_type', 'read_at'], 'prb_messages_unread_idx');

                $table->foreign('booking_id')
                    ->references('id')
                    ->on('property_rental_bookings')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('property_rental_booking_messages');
    }
};
