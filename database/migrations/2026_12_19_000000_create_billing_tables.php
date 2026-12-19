<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ftdsk+ mokėjimas ir sąskaitos (schemą patvirtino Sergej 2026-12-18, D-478; stulpelių paaiškinimai – docs/billing.md).
        // Pinigai centais, valiuta tik EUR. Kortelės duomenų čia nėra ir nebus: juos mato tik Stripe.
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('stripe_customer_id', 255)->nullable()->unique();
            $table->string('stripe_subscription_id', 255)->nullable()->unique();
            $table->string('subscription_interval', 5)->nullable();
            $table->string('subscription_status', 20)->nullable();
            $table->timestamp('subscription_cancel_at')->nullable();
            // Kainos garantija pakviestiems (D-269, D-481): iki šios datos galioja atskiras Price 19,90 € / 199 €.
            $table->date('price_locked_until')->nullable();
            $table->timestamp('payment_disputed_at')->nullable();
            $table->string('referred_by', 100)->nullable();
        });

        Schema::create('billing_profiles', function (Blueprint $table) {
            $table->ulid('account_id')->primary();
            $table->string('buyer_type', 8);
            $table->string('name', 200);
            $table->string('company_code', 20)->nullable();
            $table->string('vat_code', 20)->nullable();
            $table->string('address', 300)->nullable();
            $table->char('country', 2);
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('immediate_start_at')->nullable();
            $table->timestamps();

            $table->foreign('account_id')->references('id')->on('accounts')->cascadeOnDelete();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 12);
            $table->string('series', 10);
            $table->unsignedInteger('number');
            $table->string('full_number', 30)->unique();
            // D-480: ištrynus paskyrą dokumentas lieka (10 metų), ryšys nutrūksta, pirkėjo rekvizitai – paties dokumento eilutėje.
            $table->ulid('account_id')->nullable();
            $table->ulid('credits_invoice_id')->nullable();
            $table->timestamp('issued_at');
            $table->date('service_from');
            $table->date('service_to');
            $table->string('interval', 5);
            $table->string('buyer_type', 8);
            $table->string('buyer_name', 200);
            $table->string('buyer_company_code', 20)->nullable();
            $table->string('buyer_vat_code', 20)->nullable();
            $table->string('buyer_address', 300)->nullable();
            $table->char('buyer_country', 2);
            $table->string('buyer_email', 255);
            $table->char('currency', 3);
            $table->unsignedInteger('amount_net');
            $table->unsignedSmallInteger('vat_rate_bp');
            $table->unsignedInteger('vat_amount');
            $table->unsignedInteger('amount_gross');
            $table->string('stripe_invoice_id', 255)->nullable()->unique();
            $table->string('stripe_charge_id', 255)->nullable();
            $table->string('stripe_refund_id', 255)->nullable()->unique();
            $table->string('pdf_path', 255)->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            // Be updated_at: eilutė nesikeičia (išskyrus vieną kartą pdf_path ir pdf_sha256).
            $table->timestamp('created_at');

            $table->unique(['kind', 'series', 'number']);
            $table->index(['account_id', 'issued_at']);
            $table->index('issued_at');
            $table->foreign('account_id')->references('id')->on('accounts')->nullOnDelete();
        });

        // Atskirai: PostgreSQL neleidžia savęs nurodančio rakto, kol pirminis raktas dar nesukurtas.
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('credits_invoice_id')->references('id')->on('invoices')->restrictOnDelete();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('series', 10)->primary();
            $table->unsignedInteger('next_number');
        });

        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id', 255)->primary();
            $table->string('type', 100);
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_profiles');

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropUnique(['stripe_customer_id']);
            $table->dropUnique(['stripe_subscription_id']);
            $table->dropColumn([
                'stripe_customer_id', 'stripe_subscription_id', 'subscription_interval', 'subscription_status',
                'subscription_cancel_at', 'price_locked_until', 'payment_disputed_at', 'referred_by',
            ]);
        });
    }
};
