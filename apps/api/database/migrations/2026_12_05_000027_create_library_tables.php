<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_categories', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('library_books', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('title', 255);
            $table->string('author', 180)->nullable();
            $table->string('isbn', 32)->nullable();
            $table->unsignedInteger('total_copies')->default(0);
            $table->unsignedInteger('available_copies')->default(0);
            $table->unsignedInteger('issued_copies')->default(0);
            $table->unsignedBigInteger('late_fee_per_day_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['category_id', 'institution_id'], 'library_books_category_tenant_fk')
                ->references(['id', 'institution_id'])->on('library_categories')->restrictOnDelete();
            $table->index(['institution_id', 'title']);
        });
        DB::statement(
            'ALTER TABLE library_books ADD CONSTRAINT library_books_stock_check
             CHECK (
                total_copies >= 0
                AND available_copies >= 0
                AND issued_copies >= 0
                AND total_copies = available_copies + issued_copies
                AND available_copies <= total_copies
                AND issued_copies <= total_copies
                AND late_fee_per_day_minor >= 0
             )',
        );
        DB::statement(
            'CREATE UNIQUE INDEX library_books_tenant_isbn_unique
             ON library_books (institution_id, isbn)
             WHERE isbn IS NOT NULL AND isbn <> \'\'',
        );

        Schema::create('library_book_copies', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->string('copy_number', 80);
            $table->string('status', 20)->default('available');
            $table->timestampsTz();
            $table->unique(['institution_id', 'book_id', 'copy_number']);
            $table->unique(['id', 'institution_id']);
            $table->unique(['id', 'institution_id', 'book_id']);
            $table->foreign(['book_id', 'institution_id'], 'library_book_copies_book_tenant_fk')
                ->references(['id', 'institution_id'])->on('library_books')->restrictOnDelete();
        });
        DB::statement(
            "ALTER TABLE library_book_copies ADD CONSTRAINT library_book_copies_status_check
             CHECK (status IN ('available', 'issued', 'lost', 'withdrawn'))",
        );

        Schema::create('library_cards', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->string('card_number', 80);
            $table->string('status', 20)->default('active');
            $table->date('expires_on')->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'card_number']);
            $table->unique(['id', 'institution_id']);
            $table->unique(['id', 'institution_id', 'student_id']);
            $table->foreign(['student_id', 'institution_id'], 'library_cards_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'student_id']);
        });
        DB::statement(
            "ALTER TABLE library_cards ADD CONSTRAINT library_cards_status_check
             CHECK (status IN ('active', 'suspended', 'expired'))",
        );
        DB::statement(
            "CREATE UNIQUE INDEX library_cards_one_active_student_unique
             ON library_cards (institution_id, student_id) WHERE status = 'active'",
        );

        Schema::create('library_issues', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('card_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('book_id');
            $table->unsignedBigInteger('book_copy_id');
            $table->timestampTz('issued_at')->useCurrent();
            $table->date('due_on');
            $table->timestampTz('returned_at')->nullable();
            $table->unsignedBigInteger('late_fee_per_day_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['card_id', 'institution_id', 'student_id'], 'library_issues_card_student_tenant_fk')
                ->references(['id', 'institution_id', 'student_id'])->on('library_cards')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'library_issues_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['book_id', 'institution_id'], 'library_issues_book_tenant_fk')
                ->references(['id', 'institution_id'])->on('library_books')->restrictOnDelete();
            $table->foreign(['book_copy_id', 'institution_id', 'book_id'], 'library_issues_copy_book_tenant_fk')
                ->references(['id', 'institution_id', 'book_id'])->on('library_book_copies')->restrictOnDelete();
            $table->index(['institution_id', 'student_id', 'issued_at']);
        });
        DB::statement(
            "CREATE UNIQUE INDEX library_issues_one_active_copy_unique
             ON library_issues (institution_id, book_copy_id) WHERE returned_at IS NULL",
        );
        DB::statement(
            'ALTER TABLE library_issues ADD CONSTRAINT library_issues_dates_check
             CHECK (due_on >= issued_at::date AND (returned_at IS NULL OR returned_at >= issued_at))',
        );
        DB::statement(
            'ALTER TABLE library_issues ADD CONSTRAINT library_issues_fine_rate_check
             CHECK (late_fee_per_day_minor >= 0)',
        );
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_library_issue_history()
            RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Library issue history is immutable.';
                END IF;
                IF (to_jsonb(NEW) - 'returned_at' - 'updated_at')
                   IS DISTINCT FROM (to_jsonb(OLD) - 'returned_at' - 'updated_at')
                   OR (OLD.returned_at IS NOT NULL AND NEW.returned_at IS DISTINCT FROM OLD.returned_at) THEN
                    RAISE EXCEPTION 'Library issue history is immutable except for its single return.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER library_issue_history_immutable
            BEFORE UPDATE OR DELETE ON library_issues
            FOR EACH ROW EXECUTE FUNCTION protect_library_issue_history();
            SQL);

        Schema::create('library_fines', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('issue_id')->unique();
            $table->unsignedInteger('late_days');
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('outstanding');
            $table->timestampTz('assessed_at')->useCurrent();
            $table->foreign(['issue_id', 'institution_id'], 'library_fines_issue_tenant_fk')
                ->references(['id', 'institution_id'])->on('library_issues')->restrictOnDelete();
            $table->index(['institution_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE library_fines ADD CONSTRAINT library_fines_status_check
             CHECK (status = 'outstanding')",
        );
        DB::statement(
            'ALTER TABLE library_fines ADD CONSTRAINT library_fines_positive_check
             CHECK (late_days > 0 AND amount_minor > 0)',
        );
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_library_fine_history()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Library fine history is immutable.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER library_fine_history_immutable
            BEFORE UPDATE OR DELETE ON library_fines
            FOR EACH ROW EXECUTE FUNCTION protect_library_fine_history();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('library_fines');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_library_fine_history()');
        Schema::dropIfExists('library_issues');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_library_issue_history()');
        Schema::dropIfExists('library_cards');
        Schema::dropIfExists('library_book_copies');
        Schema::dropIfExists('library_books');
        Schema::dropIfExists('library_categories');
    }
};
