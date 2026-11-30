<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The appointment confirmation was a mail of its own, fixed in code, sent with
 * one click from the planner's menu. It becomes an ordinary standard e-mail a
 * beheerder can change, hung on "Handmatig gekozen" with "Automatisch
 * versturen", so picking it from the menu still sends it at once.
 */
return new class extends Migration
{
    private const NAME = 'Afspraakbevestiging';

    public function up(): void
    {
        if (DB::table('standard_emails')->where('name', self::NAME)->whereNull('deleted_at')->exists()) {
            return;
        }

        $now = now();

        $standard_email_id = DB::table('standard_emails')->insertGetId([
            'name' => self::NAME,
            'subject' => 'Afspraakbevestiging {{service_order_number}}',
            'body' => $this->body(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('standard_email_triggers')->insert([
            'standard_email_id' => $standard_email_id,
            'trigger' => 'manual',
            'trigger_type' => 'background',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $ids = DB::table('standard_email_triggers')
            ->where('trigger', 'manual')
            ->pluck('standard_email_id');

        DB::table('standard_emails')->whereIn('id', $ids)->where('name', self::NAME)->delete();
        DB::table('standard_email_triggers')->where('trigger', 'manual')->delete();
    }

    private function body(): string
    {
        return '<p><strong>Afspraakbevestiging</strong></p>'
            . '<p>Beste ' . $this->placeholder('customer_contact') . ',</p>'
            . '<p>Hierbij bevestigen wij uw afspraak:</p>'
            . '<p><strong>Datum:</strong> ' . $this->placeholder('event_start_date') . '<br>'
            . '<strong>Tijd:</strong> ' . $this->placeholder('event_start_time') . ' – ' . $this->placeholder('event_end_time') . '<br>'
            . '<strong>Werkbon:</strong> ' . $this->placeholder('service_order_number') . '<br>'
            . '<strong>Klant:</strong> ' . $this->placeholder('customer_name') . '</p>'
            . '<p>' . $this->placeholder('service_order_description') . '</p>'
            . '<p>Met vriendelijke groet,</p>'
            . '<p>' . $this->placeholder('company_name') . '</p>';
    }

    private function placeholder(string $name): string
    {
        $token = '{{' . $name . '}}';

        return '<span class="standard-email-placeholder" data-id="' . $token . '">' . $token . '</span>';
    }
};
