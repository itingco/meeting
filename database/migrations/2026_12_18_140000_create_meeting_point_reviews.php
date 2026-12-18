<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('meeting_point_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $t->unsignedBigInteger('owner_id')->nullable()->index();
            $t->unsignedBigInteger('editor_id');
            $t->string('department');
            $t->text('before_text');
            $t->text('after_text');
            $t->unsignedInteger('clip_start')->nullable();
            $t->unsignedInteger('clip_end')->nullable();
            $t->string('term')->nullable();
            $t->string('preferred')->nullable();
            $t->boolean('active')->default(false);
            $t->timestamp('created_at');
            $t->index(['meeting_id','id']);
        });
    }
    public function down(): void { Schema::dropIfExists('meeting_point_reviews'); }
};
