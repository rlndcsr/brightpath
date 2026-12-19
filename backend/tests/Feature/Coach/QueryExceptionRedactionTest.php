<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachAccess;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;
use Throwable;

/**
 * Redacted database exception reports (research R19, TD-10, M-6; TR-029, SPR-006).
 *
 * A QueryException (including UniqueConstraintViolationException) is reported as one entry with only: the class,
 * SQLSTATE, driver code, connection name, operation category and first application frame. Never the message, the
 * SQL (raw or interpolated), bindings, or a trace with arguments. Responses stay the generic 500, the Feature 001
 * duplicate-email handling is unchanged, and other exceptions are reported normally.
 *
 * Logs go to the "null" channel (phpunit.xml); MessageLogged events still show what a real channel would receive.
 */
class QueryExceptionRedactionTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const SAFE_KEYS = ['exception', 'sqlstate', 'driver_code', 'connection', 'operation', 'frame'];

    private const GENERIC_500 = ['message' => 'Something went wrong. Please try again.'];

    /** @var list<MessageLogged> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event;
        });
    }

    /**
     * Everything a log channel would have received, flattened to text (throwables with message and trace).
     */
    private function everythingLogged(): string
    {
        $everything = '';
        foreach ($this->logged as $event) {
            $everything .= $event->level.' '.$event->message;
            foreach ($event->context as $key => $value) {
                $everything .= ' '.$key.'='.($value instanceof Throwable
                    ? $value->getMessage().' '.$value->getTraceAsString()
                    : json_encode($value));
            }
        }

        return $everything;
    }

    private function assertOneRedactedEntry(string $exceptionClass, string $operation): MessageLogged
    {
        $this->assertCount(1, $this->logged, 'Exactly one entry: the default report is stopped.');
        $entry = $this->logged[0];

        $this->assertSame('error', $entry->level);
        $this->assertSame('Database query failed.', $entry->message);
        $this->assertSame(self::SAFE_KEYS, array_keys($entry->context));

        foreach ($entry->context as $key => $value) {
            $this->assertTrue($value === null || is_scalar($value), "{$key} is a plain value, never an object or trace.");
        }

        $this->assertSame($exceptionClass, $entry->context['exception']);
        $this->assertSame('sqlite', $entry->context['connection']);
        $this->assertSame($operation, $entry->context['operation']);
        $this->assertIsString($entry->context['sqlstate']);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{5}$/', $entry->context['sqlstate']);
        $this->assertNotNull($entry->context['driver_code']);

        return $entry;
    }

    /**
     * @param  list<string>  $needles
     */
    private function assertNotLogged(array $needles): void
    {
        $everything = $this->everythingLogged();

        foreach ($needles as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $everything);
        }

        foreach (['SQL:', 'Connection:', 'SQLSTATE[', base_path(), str_replace('\\', '/', base_path())] as $needle) {
            $this->assertStringNotContainsString($needle, $everything);
        }
    }

    public function test_a_failed_write_on_a_feature_001_route_logs_no_values_and_returns_the_generic_500(): void
    {
        $user = $this->makeUser(['email' => 'redaction-a@example.com']);
        $this->signIn($user->email)->assertOk();

        DB::statement("CREATE TRIGGER redaction_forced_failure BEFORE UPDATE ON user_profiles
            BEGIN SELECT RAISE(ABORT, 'forced failure detail'); END");

        $bio = 'Fictional private bio Q7X4 for the redaction test';
        $this->logged = [];

        $response = $this->api('PATCH', '/api/v1/profile', ['bio' => $bio]);

        $response->assertStatus(500)->assertExactJson(self::GENERIC_500);
        $entry = $this->assertOneRedactedEntry(QueryException::class, 'update');
        $this->assertMatchesRegularExpression('#^app/[A-Za-z0-9/_]+\.php:\d+$#', $entry->context['frame']);
        $this->assertNotLogged([$bio, 'Q7X4', 'redaction-a@example.com', 'forced failure detail', 'user_profiles', 'update "', 'set "']);
    }

    public function test_a_failed_read_on_a_feature_001_route_logs_no_sql(): void
    {
        $user = $this->makeUser(['email' => 'redaction-b@example.com']);
        $this->signIn($user->email)->assertOk();

        Schema::drop('user_profiles');
        $this->logged = [];

        $this->api('GET', '/api/v1/profile')->assertStatus(500)->assertExactJson(self::GENERIC_500);

        $entry = $this->assertOneRedactedEntry(QueryException::class, 'select');
        $this->assertStringStartsWith('app/', (string) $entry->context['frame']);
        $this->assertNotLogged(['redaction-b@example.com', 'user_profiles', 'no such table', 'select *', 'from "']);
    }

    public function test_a_failure_in_coach_code_is_redacted(): void
    {
        $user = $this->makeCoachAccount(['email' => 'redaction-c@example.com']);
        Schema::drop('coach_onboarding_drafts');

        try {
            app(CoachAccess::class)->state($user);
            $this->fail('The read should fail.');
        } catch (QueryException $e) {
            app(ExceptionHandler::class)->report($e);
        }

        $entry = $this->assertOneRedactedEntry(QueryException::class, 'select');
        $this->assertSame('app/Coach/CoachAccess.php', explode(':', (string) $entry->context['frame'])[0]);
        $this->assertNotLogged(['redaction-c@example.com', 'coach_onboarding_drafts', 'no such table']);
    }

    public function test_a_failed_read_on_a_coach_route_logs_no_sql_and_returns_the_generic_500(): void
    {
        $user = $this->makeUser(['email' => 'redaction-e@example.com']);
        $this->signIn($user->email)->assertOk();

        Schema::drop('coach_profiles');
        $this->logged = [];

        $this->api('GET', '/api/v1/coach')->assertStatus(500)->assertExactJson(self::GENERIC_500);

        $entry = $this->assertOneRedactedEntry(QueryException::class, 'select');
        $this->assertSame('app/Coach/CoachAccess.php', explode(':', (string) $entry->context['frame'])[0]);
        $this->assertNotLogged(['redaction-e@example.com', 'coach_profiles', 'no such table', 'select *']);
    }

    public function test_a_unique_violation_is_redacted_and_keeps_its_class(): void
    {
        User::factory()->create(['email' => 'redaction-d@example.com']);

        try {
            DB::table('users')->insert([
                'email' => 'redaction-d@example.com',
                'password' => Hash::make('Fictional-Pass-2026!'),
                'status' => 'active',
            ]);
            $this->fail('The insert should fail.');
        } catch (UniqueConstraintViolationException $e) {
            app(ExceptionHandler::class)->report($e);
        }

        $entry = $this->assertOneRedactedEntry(UniqueConstraintViolationException::class, 'insert');
        $this->assertNull($entry->context['frame'], 'No application frame: the query ran from the test.');
        $this->assertNotLogged(['redaction-d@example.com', 'UNIQUE constraint failed', 'users.email', '$2y$', '$argon']);
    }

    public function test_ddl_and_other_statements_are_categorized_without_sql(): void
    {
        foreach (['ddl' => 'CREATE TABLE users (id integer)', 'other' => 'PRAGMA definitely_not_a_pragma_fn(1) junk'] as $operation => $sql) {
            $this->logged = [];

            try {
                DB::statement($sql);
                $this->fail("{$operation} should fail.");
            } catch (QueryException $e) {
                app(ExceptionHandler::class)->report($e);
            }

            $this->assertOneRedactedEntry(QueryException::class, $operation);
            $this->assertNotLogged(['CREATE TABLE', 'PRAGMA', 'definitely_not']);
        }
    }

    public function test_the_feature_001_duplicate_email_race_is_unchanged_and_not_reported(): void
    {
        $this->enableRegistration();

        // As in RegistrationTest: another request inserts the same email after validation passed.
        User::creating(function (User $user) {
            if ($user->email === 'redaction-race@example.com') {
                DB::table('users')->insert([
                    'email' => 'redaction-race@example.com',
                    'password' => Hash::make('Another-Fictional-Pass-1'),
                    'status' => 'active',
                ]);
            }
        });

        $response = $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => 'redaction-race@example.com']));

        $response->assertUnprocessable()->assertJsonPath('errors.email', [RegisterRequest::DUPLICATE_EMAIL_MESSAGE]);
        $this->assertSame([], array_filter($this->logged, fn (MessageLogged $e) => $e->message === 'Database query failed.'));
    }

    public function test_a_non_database_exception_is_reported_normally(): void
    {
        $exception = new RuntimeException('Fictional non-database failure');

        app(ExceptionHandler::class)->report($exception);

        $this->assertCount(1, $this->logged);
        $this->assertSame('Fictional non-database failure', $this->logged[0]->message);
        $this->assertSame($exception, $this->logged[0]->context['exception'] ?? null);
    }
}
