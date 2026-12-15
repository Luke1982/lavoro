<?php

namespace App\Http\Middleware;

use App\Domain\Offline\OfflineContext;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Saves from screens that keep working without internet.
 *
 * The phone names each one with X-Offline-Save, an id it made itself, already on
 * the first attempt. The same id twice is carried out once: a phone that lost
 * the connection while the answer was on its way keeps the save and sends it
 * again later, and the second answer then says it was already done: the first
 * answer again when that was JSON, so the id of what the save made is not lost
 * with it. A save that is refused forgets its id, so it can be tried again
 * after the cause is fixed.
 *
 * Only a save that waited on the phone also carries X-Offline-Performed-At, the
 * moment it was made. That moment then dates what it records (OfflineContext),
 * and the trail says it was done without internet.
 *
 * Everything else about the request is the screen's own route, Form Request
 * and controller: there is no second way in for saves made offline.
 */
class ReplaysOfflineSaves
{
    public const SAVE_HEADER = 'X-Offline-Save';

    public const PERFORMED_AT_HEADER = 'X-Offline-Performed-At';

    public const ABANDONED_AFTER_MINUTES = 10;

    private const KEPT_ANSWER_BYTES = 16384;

    public function __construct(private OfflineContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $save_id = $request->header(self::SAVE_HEADER);

        if ($save_id === null || $request->isMethodSafe() || !Str::isUuid($save_id)) {
            return $next($request);
        }

        $performed_at = $request->hasHeader(self::PERFORMED_AT_HEADER) ? $this->performedAt($request) : null;

        if (!$this->claim($save_id, $request, $performed_at)) {
            return $this->alreadyReceived($save_id);
        }

        try {
            $response = $performed_at
                ? $this->context->run($performed_at, fn () => $next($request))
                : $next($request);
        } catch (Throwable $e) {
            $this->forget($save_id);

            throw $e;
        }

        if ($this->succeeded($request, $response)) {
            DB::table('offline_saves')->where('save_id', $save_id)->update([
                'finished_at' => now(),
                'answer' => $this->answerToKeep($response),
            ]);
        } else {
            $this->forget($save_id);
        }

        return $response;
    }

    /**
     * Takes this id for the request. False when an earlier attempt holds it: one
     * that finished, or one still under way. An attempt the server never
     * finished -- killed by a time limit, out of memory -- gives it up after
     * ABANDONED_AFTER_MINUTES, or every retry would hear "still busy" forever.
     */
    private function claim(string $save_id, Request $request, ?DateTimeImmutable $performed_at): bool
    {
        try {
            DB::table('offline_saves')->insert([
                'save_id' => $save_id,
                'user_id' => $request->user()?->id,
                'method' => $request->method(),
                'path' => Str::limit('/' . $request->path(), 250, ''),
                'performed_at' => $performed_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return DB::table('offline_saves')
                ->where('save_id', $save_id)
                ->where('user_id', $request->user()?->id)
                ->whereNull('finished_at')
                ->where('updated_at', '<', now()->subMinutes(self::ABANDONED_AFTER_MINUTES))
                ->update(['updated_at' => now()]) === 1;
        }
    }

    /**
     * When the mechanic pressed the button. Never later than now: a phone with
     * its clock ahead would otherwise date the trail in the future.
     */
    private function performedAt(Request $request): DateTimeImmutable
    {
        $now = CarbonImmutable::now();

        try {
            $claimed = CarbonImmutable::parse((string) $request->header(self::PERFORMED_AT_HEADER));
        } catch (Throwable) {
            return $now;
        }

        return min($claimed, $now);
    }

    /**
     * Done already: the phone may forget it, and gets the first attempt's answer
     * again when there was one to keep (the id of what it made). Still under
     * way, from a first attempt whose answer never arrived: the phone asks again
     * later, because that attempt can still fail.
     */
    private function alreadyReceived(string $save_id): Response
    {
        $save = DB::table('offline_saves')->where('save_id', $save_id)->first(['finished_at', 'answer']);

        if ($save?->finished_at === null) {
            return response()->json(['message' => 'Deze wijziging wordt nog verwerkt.'], 409);
        }

        return $save->answer === null
            ? response()->json(['already_received' => true])
            : response($save->answer, 200, ['Content-Type' => 'application/json']);
    }

    /** A JSON answer small enough to keep; a redirect or a page is not needed again. */
    private function answerToKeep(Response $response): ?string
    {
        if (!$response instanceof JsonResponse) {
            return null;
        }

        $content = $response->getContent();

        return strlen($content) <= self::KEPT_ANSWER_BYTES ? $content : null;
    }

    /**
     * Below 400 and no validation errors flashed by this request. A form that
     * fails validation answers with a redirect back; errors flashed by an
     * earlier request are still in the session and say nothing about this one.
     */
    private function succeeded(Request $request, Response $response): bool
    {
        $flashed = $request->hasSession() ? $request->session()->get('_flash.new', []) : [];

        return $response->getStatusCode() < 400 && !in_array('errors', $flashed, true);
    }

    private function forget(string $save_id): void
    {
        DB::table('offline_saves')->where('save_id', $save_id)->delete();
    }
}
