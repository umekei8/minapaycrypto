<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Agent applications get the merchant review's three steps: documents, screening, contract.
        Schema::table('agent_applications', function (Blueprint $table) {
            $table->string('screening', 16)->nullable()->after('documents');       // ok, more, ng
            $table->string('industry_check', 16)->nullable()->after('screening');  // business check: ok, ng
            $table->string('decision_reason')->nullable()->after('review_memo');   // shown to the applicant on a document request
            $table->unsignedBigInteger('assignee_id')->nullable()->after('decision_reason');
            $table->dateTime('merchant_review_agreed_at')->nullable()->after('terms_agreed_at');
        });
        // Open applications restart at step 1; each document gets a review status.
        foreach (DB::table('agent_applications')->get(['id', 'status', 'documents']) as $row) {
            $docs = array_map(fn ($d) => $d + ['status' => 'pending'], json_decode($row->documents, true) ?: []);
            DB::table('agent_applications')->where('id', $row->id)->update([
                'documents' => json_encode($docs, JSON_UNESCAPED_UNICODE),
                'status' => $row->status === 'review' ? 'documents' : $row->status,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('agent_applications')->whereIn('status', ['documents', 'incomplete', 'contract'])->update(['status' => 'review']);
        Schema::table('agent_applications', function (Blueprint $table) {
            $table->dropColumn(['screening', 'industry_check', 'decision_reason', 'assignee_id', 'merchant_review_agreed_at']);
        });
    }
};
