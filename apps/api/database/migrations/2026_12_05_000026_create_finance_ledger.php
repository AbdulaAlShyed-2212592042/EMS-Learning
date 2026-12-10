<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('account_type', 20);
            $table->string('name', 160);
            $table->string('reference', 120)->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->smallInteger('is_active')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'account_type', 'is_active']);
        });
        DB::statement(
            "ALTER TABLE finance_accounts ADD CONSTRAINT finance_accounts_values_check
             CHECK (
                 account_type IN ('bank', 'cash', 'income', 'expense', 'equity')
                 AND currency = 'BDT'
                 AND is_active IN (0, 1)
             )",
        );

        Schema::create('finance_ledger_transactions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('transaction_type', 24);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->date('occurred_on');
            $table->string('reference', 120)->nullable();
            $table->string('description', 500)->nullable();
            $table->smallInteger('status')->default(0);
            $table->unsignedBigInteger('reversal_of_transaction_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('posted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->unique(['institution_id', 'reversal_of_transaction_id'], 'finance_ledger_reversal_unique');
            $table->foreign(
                ['reversal_of_transaction_id', 'institution_id'],
                'finance_ledger_reversal_tenant_fk',
            )->references(['id', 'institution_id'])
                ->on('finance_ledger_transactions')
                ->restrictOnDelete();
            $table->index(['institution_id', 'transaction_type', 'occurred_on', 'status']);
            $table->index(['institution_id', 'occurred_on', 'status']);
        });
        DB::statement(
            "ALTER TABLE finance_ledger_transactions ADD CONSTRAINT finance_ledger_transactions_values_check
             CHECK (
                 transaction_type IN ('income', 'expense', 'opening_balance', 'transfer', 'reversal')
                 AND amount_minor > 0
                 AND currency = 'BDT'
                 AND status IN (0, 1)
                 AND (
                     (status = 0 AND posted_by IS NULL AND posted_at IS NULL)
                     OR (status = 1 AND posted_by IS NOT NULL AND posted_at IS NOT NULL)
                 )
                 AND (
                     (transaction_type = 'reversal' AND reversal_of_transaction_id IS NOT NULL)
                     OR (transaction_type <> 'reversal' AND reversal_of_transaction_id IS NULL)
                 )
             )",
        );

        Schema::create('finance_ledger_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['transaction_id', 'account_id', 'institution_id']);
            $table->foreign(['transaction_id', 'institution_id'], 'finance_ledger_postings_transaction_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('finance_ledger_transactions')
                ->cascadeOnDelete();
            $table->foreign(['account_id', 'institution_id'], 'finance_ledger_postings_account_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('finance_accounts')
                ->restrictOnDelete();
            $table->index(['institution_id', 'account_id', 'transaction_id']);
        });
        DB::statement(
            'ALTER TABLE finance_ledger_postings ADD CONSTRAINT finance_ledger_postings_side_check
             CHECK (
                 (debit_minor > 0 AND credit_minor = 0)
                 OR (debit_minor = 0 AND credit_minor > 0)
             )',
        );

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_posted_finance_transaction()
            RETURNS trigger AS $$
            BEGIN
                IF OLD.status = 1 THEN
                    RAISE EXCEPTION 'Posted finance transactions are immutable.';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER finance_ledger_transaction_immutable
            BEFORE UPDATE OR DELETE ON finance_ledger_transactions
            FOR EACH ROW EXECUTE FUNCTION protect_posted_finance_transaction();
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION validate_finance_transaction_posting()
            RETURNS trigger AS $$
            DECLARE
                posting_count integer;
                debit_total numeric;
                credit_total numeric;
                debit_type text;
                credit_type text;
                original_status smallint;
                prior_status smallint;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    prior_status := OLD.status;
                END IF;
                IF NEW.status = 1 AND (TG_OP = 'INSERT' OR prior_status = 0) THEN
                    SELECT COUNT(*), COALESCE(SUM(debit_minor), 0), COALESCE(SUM(credit_minor), 0)
                    INTO posting_count, debit_total, credit_total
                    FROM finance_ledger_postings
                    WHERE transaction_id = NEW.id AND institution_id = NEW.institution_id;

                    IF posting_count <> 2 OR debit_total <> NEW.amount_minor OR credit_total <> NEW.amount_minor THEN
                        RAISE EXCEPTION 'A finance transaction must post exactly two balanced lines.';
                    END IF;

                    SELECT debit_account.account_type, credit_account.account_type
                    INTO debit_type, credit_type
                    FROM finance_ledger_postings AS debit_line
                    JOIN finance_accounts AS debit_account
                      ON debit_account.id = debit_line.account_id
                     AND debit_account.institution_id = debit_line.institution_id
                    CROSS JOIN finance_ledger_postings AS credit_line
                    JOIN finance_accounts AS credit_account
                      ON credit_account.id = credit_line.account_id
                     AND credit_account.institution_id = credit_line.institution_id
                    WHERE debit_line.transaction_id = NEW.id
                      AND debit_line.institution_id = NEW.institution_id
                      AND debit_line.debit_minor > 0
                      AND credit_line.transaction_id = NEW.id
                      AND credit_line.institution_id = NEW.institution_id
                      AND credit_line.credit_minor > 0;

                    IF NEW.transaction_type = 'income'
                       AND NOT (debit_type IN ('bank', 'cash') AND credit_type = 'income') THEN
                        RAISE EXCEPTION 'Income must debit a bank or cash account and credit an income account.';
                    ELSIF NEW.transaction_type = 'expense'
                       AND NOT (debit_type = 'expense' AND credit_type IN ('bank', 'cash')) THEN
                        RAISE EXCEPTION 'Expense must debit an expense account and credit a bank or cash account.';
                    ELSIF NEW.transaction_type = 'opening_balance'
                       AND NOT (debit_type IN ('bank', 'cash') AND credit_type = 'equity') THEN
                        RAISE EXCEPTION 'Opening balance must debit a bank or cash account and credit equity.';
                    ELSIF NEW.transaction_type = 'transfer'
                       AND NOT (debit_type IN ('bank', 'cash') AND credit_type IN ('bank', 'cash')) THEN
                        RAISE EXCEPTION 'Transfers must move value between bank or cash accounts.';
                    END IF;

                    IF NEW.transaction_type = 'reversal' THEN
                        SELECT status INTO original_status
                        FROM finance_ledger_transactions
                        WHERE id = NEW.reversal_of_transaction_id
                          AND institution_id = NEW.institution_id;

                        IF original_status IS DISTINCT FROM 1 OR EXISTS (
                            SELECT 1
                            FROM finance_ledger_postings AS reversal_line
                            LEFT JOIN finance_ledger_postings AS original_line
                              ON original_line.transaction_id = NEW.reversal_of_transaction_id
                             AND original_line.institution_id = NEW.institution_id
                             AND original_line.account_id = reversal_line.account_id
                             AND original_line.debit_minor = reversal_line.credit_minor
                             AND original_line.credit_minor = reversal_line.debit_minor
                            WHERE reversal_line.transaction_id = NEW.id
                              AND reversal_line.institution_id = NEW.institution_id
                              AND original_line.id IS NULL
                        ) THEN
                            RAISE EXCEPTION 'A reversal must exactly reverse a posted transaction.';
                        END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER finance_ledger_transaction_posting_check
            BEFORE INSERT OR UPDATE OF status ON finance_ledger_transactions
            FOR EACH ROW EXECUTE FUNCTION validate_finance_transaction_posting();
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_posted_finance_posting()
            RETURNS trigger AS $$
            DECLARE
                target_transaction_id bigint;
                target_institution_id bigint;
                target_status smallint;
                old_status smallint;
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    SELECT status INTO old_status
                    FROM finance_ledger_transactions
                    WHERE id = OLD.transaction_id AND institution_id = OLD.institution_id;
                    IF old_status = 1 THEN
                        RAISE EXCEPTION 'Postings for a posted finance transaction are immutable.';
                    END IF;
                END IF;
                IF TG_OP = 'INSERT' OR TG_OP = 'UPDATE' THEN
                    target_transaction_id := NEW.transaction_id;
                    target_institution_id := NEW.institution_id;
                    SELECT status INTO target_status
                    FROM finance_ledger_transactions
                    WHERE id = target_transaction_id AND institution_id = target_institution_id;
                    IF target_status = 1 THEN
                        RAISE EXCEPTION 'Postings for a posted finance transaction are immutable.';
                    END IF;
                    RETURN NEW;
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER finance_ledger_posting_immutable
            BEFORE INSERT OR UPDATE OR DELETE ON finance_ledger_postings
            FOR EACH ROW EXECUTE FUNCTION protect_posted_finance_posting();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_ledger_postings');
        Schema::dropIfExists('finance_ledger_transactions');
        Schema::dropIfExists('finance_accounts');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_posted_finance_posting()');
        DB::unprepared('DROP FUNCTION IF EXISTS validate_finance_transaction_posting()');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_posted_finance_transaction()');
    }
};
