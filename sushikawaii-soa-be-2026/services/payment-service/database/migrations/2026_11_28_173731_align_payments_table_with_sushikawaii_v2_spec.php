<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * 1. Rename columns to match specification.
         */
        DB::statement("
            ALTER TABLE payments
            RENAME COLUMN payment_reference TO txn_ref
        ");

        DB::statement("
            ALTER TABLE payments
            RENAME COLUMN payment_method TO provider
        ");

        DB::statement("
            ALTER TABLE payments
            RENAME COLUMN gateway_transaction_no
            TO vnp_transaction_no
        ");

        DB::statement("
            ALTER TABLE payments
            RENAME COLUMN gateway_response_code
            TO response_code
        ");

        /*
         * 2. Convert amount to NUMERIC(12,2).
         */
        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN amount TYPE NUMERIC(12,2)
            USING amount::NUMERIC(12,2)
        ");

        /*
         * 3. Ensure order_id contains valid UUID values.
         */
        DB::statement("
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM payments
                    WHERE order_id !~*
                    '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'
                ) THEN
                    RAISE EXCEPTION
                    'Cannot convert order_id: invalid UUID value found.';
                END IF;
            END
            $$
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN order_id TYPE UUID
            USING order_id::UUID
        ");

        /*
         * 4. Convert old payment statuses.
         */
        DB::statement("
            UPDATE payments
            SET status = 'PAID'
            WHERE status = 'SUCCESS'
        ");

        DB::statement("
            UPDATE payments
            SET status = 'FAILED'
            WHERE status = 'EXPIRED'
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN status SET DEFAULT 'PENDING'
        ");

        /*
         * 5. Add original VNPAY callback data.
         */
        DB::statement("
            ALTER TABLE payments
            ADD COLUMN raw_callback_json JSONB NULL
        ");

        /*
         * 6. Convert timestamps to TIMESTAMPTZ.
         * Existing Laravel timestamps are interpreted as UTC.
         */
        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN paid_at TYPE TIMESTAMPTZ
            USING paid_at AT TIME ZONE 'UTC'
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN expired_at TYPE TIMESTAMPTZ
            USING expired_at AT TIME ZONE 'UTC'
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN created_at TYPE TIMESTAMPTZ
            USING created_at AT TIME ZONE 'UTC'
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN updated_at TYPE TIMESTAMPTZ
            USING updated_at AT TIME ZONE 'UTC'
        ");

        /*
         * 7. Convert BIGINT primary key to UUID.
         */
        DB::statement("
            ALTER TABLE payments
            ADD COLUMN new_uuid_id UUID
        ");

        DB::statement("
            UPDATE payments
            SET new_uuid_id = gen_random_uuid()
        ");

        DB::statement("
            ALTER TABLE payments
            DROP CONSTRAINT IF EXISTS payments_pkey
        ");

        DB::statement("
            ALTER TABLE payments
            DROP COLUMN id
        ");

        DB::statement("
            ALTER TABLE payments
            RENAME COLUMN new_uuid_id TO id
        ");

        DB::statement("
            ALTER TABLE payments
            ALTER COLUMN id SET NOT NULL
        ");

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT payments_pkey PRIMARY KEY (id)
        ");
    }

    public function down(): void
    {
        throw new RuntimeException(
            'This migration changes the primary key from BIGINT to UUID. '
            . 'Restore the database from backup to reverse it safely.'
        );
    }
};
