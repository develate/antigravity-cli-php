<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Tests;

use Develate\AntigravityCli\Event\Event;
use Develate\AntigravityCli\Event\StepUpdateEvent;
use Develate\AntigravityCli\Exception\ProcessCancelled;
use Develate\AntigravityCli\Exception\ProcessFailed;
use Develate\AntigravityCli\Exception\RunFailed;
use Develate\AntigravityCli\Session;
use Develate\AntigravityCli\SessionOptions;
use Develate\AntigravityCli\Tests\Support\Fixtures;
use Develate\AntigravityCli\Tests\Support\ScriptedTransport;
use Develate\AntigravityCli\Transport\RunMode;
use Develate\AntigravityCli\Value\ResultStatus;
use Develate\AntigravityCli\Value\StepType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    public function test_missing_conversation_preserves_the_failure_and_requested_id(): void
    {
        $transport = new ScriptedTransport([[
            '{"event":"result","result":{"conversation_id":"missing","status":"ERROR","error":"conversation not found","finished_reason":"error","num_turns":0}}',
        ]], 1);
        $session = new Session($transport, new SessionOptions, conversationId: 'missing');
        $run = $session->stream('continue');

        self::assertSame(1, $run->result()->exitCode);
        self::assertSame('missing', $session->id());
        self::assertCount(1, $transport->requests);
        $this->expectException(RunFailed::class);
        $this->expectExceptionMessage('conversation not found');
        $run->resultOrFail();
    }

    public function test_resume_never_switches_to_a_replacement_conversation(): void
    {
        foreach ([Fixtures::init(), '{"event":"result","result":{"conversation_id":"other","status":"SUCCESS"}}'] as $line) {
            $session = new Session(new ScriptedTransport([[$line]]), new SessionOptions, conversationId: 'original');
            try {
                $session->query('continue');
                self::fail('Unexpected replacement conversation.');
            } catch (RunFailed $failure) {
                self::assertStringContainsString('different conversation', $failure->getMessage());
                self::assertSame('original', $session->id());
            }
        }
    }

    public function test_empty_usage_does_not_make_the_next_cumulative_reading_a_turn_total(): void
    {
        $session = $this->session([
            ['{"event":"result","result":{"status":"SUCCESS","num_turns":1,"usage":{"input_tokens":10}}}'],
            ['{"event":"result","result":{"status":"SUCCESS","num_turns":2,"usage":{}}}'],
            ['{"event":"result","result":{"status":"SUCCESS","num_turns":3,"usage":{"input_tokens":60}}}'],
        ]);
        $session->query('first');
        $session->query('second');
        self::assertNull($session->query('third')->usage);
    }

    public function test_structured_values_and_command_output_survive_the_stream(): void
    {
        $result = $this->session([[
            '{"event":"step_update","step_update":{"step_index":1,"step_type":"tool","state":"DONE","tool_name":"run_command","tool_info":{"parameters":{"CommandLine":"pwd"},"output":"/work"}}}',
            '{"event":"step_update","step_update":{"step_index":2,"step_type":"checkpoint","state":"DONE","usage":{"input_tokens":2}}}',
            '{"event":"result","result":{"status":"SUCCESS","response":"false","structured_output":false,"json_schema":{"type":"boolean"}}}',
        ]])->query('check');

        self::assertSame('/work', $result->commands()[0]->output);
        self::assertSame(StepType::Checkpoint, $result->events[1]->stepType);
        self::assertSame(2, $result->usage?->inputTokens);
        self::assertFalse($result->structuredOutput);
        self::assertSame(['type' => 'boolean'], $result->jsonSchema);
        self::assertSame('false', $result->text);
    }

    public function test_a_turn_yields_its_text_and_conversation_id(): void
    {
        $session = $this->session([Fixtures::simpleTurn()]);

        $result = $session->query('Say PONG');

        self::assertSame("PONG.\n", $result->text);
        self::assertSame(Fixtures::CONVERSATION, $result->conversationId);
        self::assertSame(ResultStatus::Success, $result->status);
        self::assertTrue($result->isSuccess());
        self::assertNull($result->finishedReason);
    }

    public function test_the_conversation_id_comes_from_the_cli_and_is_reused(): void
    {
        $transport = new ScriptedTransport([Fixtures::simpleTurn(), Fixtures::resumedTurn()]);
        $session = new Session($transport, new SessionOptions);

        self::assertNull($session->id());

        $session->query('Say PONG');
        self::assertSame(Fixtures::CONVERSATION, $session->id());

        $session->query('What did I ask?');

        self::assertSame(RunMode::Start, $transport->requests[0]->mode);
        self::assertNull($transport->requests[0]->conversationId);
        self::assertSame(RunMode::Resume, $transport->requests[1]->mode);
        self::assertSame(Fixtures::CONVERSATION, $transport->requests[1]->conversationId);
    }

    #[DataProvider('earlyResults')]
    public function test_early_termination_keeps_partial_text_reason_status_and_exit_code(string $reason, string $status, int $exitCode): void
    {
        $line = json_encode(['event' => 'result', 'result' => [
            'conversation_id' => 'partial',
            'status' => $status,
            'response' => 'Partial answer',
            'finished_reason' => $reason,
        ]], JSON_THROW_ON_ERROR);
        $run = (new Session(new ScriptedTransport([[$line]], $exitCode), new SessionOptions))->stream('anything');
        $result = $run->result();

        self::assertSame('Partial answer', $result->text);
        self::assertSame($reason, $result->finishedReason);
        self::assertSame($exitCode, $result->exitCode);
        self::assertSame(ResultStatus::parse($status), $result->status);

        if ($status === 'SUCCESS') {
            self::assertSame($result, $run->resultOrFail());
        } else {
            $this->expectException(RunFailed::class);
            $run->resultOrFail();
        }
    }

    public static function earlyResults(): iterable
    {
        yield 'timeout error exit zero' => ['print_timeout', 'ERROR', 0];
        yield 'timeout error exit two' => ['print_timeout', 'ERROR', 2];
        yield 'interrupted' => ['interrupted', 'ERROR', 1];
        yield 'unknown reason' => ['future_reason', 'ERROR', 7];
        yield 'success stays success' => ['future_reason', 'SUCCESS', 2];
    }

    /**
     * The CLI's result usage counts the whole conversation. A second turn that
     * reported it as its own would charge the first turn twice.
     */
    public function test_a_turns_usage_is_its_own_steps_not_the_conversation_total(): void
    {
        $transport = new ScriptedTransport([Fixtures::simpleTurn(), Fixtures::resumedTurn()]);
        $session = new Session($transport, new SessionOptions);

        $first = $session->query('Say PONG');
        self::assertNotNull($first->usage);
        self::assertSame(5087, $first->usage->inputTokens);

        $second = $session->query('What did I ask?');
        self::assertNotNull($second->usage);
        self::assertSame(13433, $second->usage->inputTokens, 'the second turn must not include the first turn');
        self::assertSame(9, $second->usage->outputTokens);

        self::assertNotNull($second->cumulativeUsage);
        self::assertSame(18520, $second->cumulativeUsage->inputTokens);
    }

    public function test_denied_actions_are_surfaced(): void
    {
        $result = $this->session([Fixtures::deniedTurn()])->query('run something');

        self::assertTrue($result->hasDenials());
        self::assertSame('RunCommand', $result->deniedActions[0]->displayName);

        $commands = $result->commands();
        self::assertCount(1, $commands);
        self::assertSame('pwd && ls -la', $commands[0]->commandLine);
        self::assertTrue($commands[0]->failed);
    }

    /**
     * A step is reported repeatedly as it progresses; merging on its index is
     * what keeps one tool call from being counted as several.
     */
    public function test_repeated_updates_to_one_step_describe_one_tool_call(): void
    {
        $result = $this->session([Fixtures::deniedTurn()])->query('run something');

        self::assertCount(1, $result->toolCalls());
        self::assertSame('run_command', $result->toolCalls()[0]->name);
    }

    /**
     * CLI 1.6.2 runs parallel-safe tools of one turn at the same time.
     */
    public function test_interleaved_tool_updates_stay_with_their_own_call(): void
    {
        $step = static fn (int $index, string $state, array $info): string => (string) json_encode(['event' => 'step_update', 'step_update' => [
            'conversation_id' => Fixtures::CONVERSATION,
            'step_index' => $index,
            'state' => $state,
            'step_type' => 'tool',
            'tool_name' => 'run_command',
            'tool_info' => $info,
        ]]);
        $transport = new ScriptedTransport([[
            Fixtures::init(),
            $step(3, 'ACTIVE', ['parameters' => ['CommandLine' => 'first']]),
            $step(4, 'ACTIVE', ['parameters' => ['CommandLine' => 'second']]),
            $step(4, 'DONE', ['output' => 'two']),
            $step(3, 'ERROR', ['error' => ['type' => 'TOOL_ERROR', 'message' => 'one failed']]),
            '{"event":"result","result":{"conversation_id":"'.Fixtures::CONVERSATION.'","status":"SUCCESS","response":"done","num_turns":1}}',
        ]]);

        [$first, $second] = (new Session($transport, new SessionOptions))->query('go')->commands();

        self::assertSame(['first', true, null], [$first->commandLine, $first->failed, $first->output]);
        self::assertSame(['second', false, 'two'], [$second->commandLine, $second->failed, $second->output]);
    }

    public function test_an_unsuccessful_turn_is_reported_rather_than_thrown(): void
    {
        $session = $this->session([[
            Fixtures::init(),
            '{"event":"result","result":{"conversation_id":"","status":"ERROR","response":"","error":"stream input message is missing the \"event\" field","duration_seconds":0,"num_turns":0,"usage":{}}}',
        ]]);

        $result = $session->query('anything');

        self::assertFalse($result->isSuccess());
        self::assertSame(ResultStatus::Error, $result->status);
        self::assertStringContainsString('missing the "event" field', (string) $result->error);
    }

    /**
     * The CLI can end without answering. There is no result to report, so the
     * turn fails rather than returning a silently empty one.
     */
    public function test_result_or_fail_turns_an_unsuccessful_turn_into_an_exception(): void
    {
        $run = $this->session([[
            Fixtures::init(),
            '{"event":"result","result":{"conversation_id":"c","status":"ERROR","response":"","error":"quota exhausted","num_turns":0,"usage":{}}}',
        ]])->stream('anything');

        self::assertFalse($run->result()->isSuccess());

        $this->expectException(RunFailed::class);
        $this->expectExceptionMessage('quota exhausted');

        $run->resultOrFail();
    }

    public function test_a_stream_that_ends_before_the_result_fails(): void
    {
        $session = $this->session([[Fixtures::init()]], exitCode: 1);

        $this->expectException(ProcessFailed::class);

        $session->query('anything');
    }

    public function test_unknown_events_are_carried_through(): void
    {
        $session = $this->session([[
            Fixtures::init(),
            '{"event":"something_new","payload":{"a":1}}',
            '{"event":"result","result":{"conversation_id":"c","status":"SUCCESS","response":"ok","num_turns":1,"usage":{}}}',
        ]]);

        $result = $session->query('hi');

        $names = array_map(static fn (Event $event): string => $event->name(), $result->events());
        self::assertContains('something_new', $names);
        self::assertSame('ok', $result->text);
    }

    public function test_malformed_lines_do_not_derail_a_turn(): void
    {
        $session = $this->session([[
            Fixtures::init(),
            'not json at all',
            '{"event":"result","result":{"conversation_id":"c","status":"SUCCESS","response":"ok","num_turns":1,"usage":{}}}',
        ]]);

        self::assertSame('ok', $session->query('hi')->text);
    }

    public function test_a_cancelled_run_stops(): void
    {
        $session = $this->session([Fixtures::simpleTurn()]);
        $run = $session->stream('Say PONG');
        $run->cancel();

        $this->expectException(ProcessCancelled::class);

        $run->result();
    }

    public function test_a_run_streams_events_as_they_arrive(): void
    {
        $session = $this->session([Fixtures::simpleTurn()]);

        $seen = [];
        foreach ($session->stream('Say PONG') as $event) {
            $seen[] = $event->name();
        }

        self::assertSame('init', $seen[0]);
        self::assertSame('result', $seen[array_key_last($seen)]);
        self::assertContains('step_update', $seen);
    }

    public function test_listeners_see_every_event(): void
    {
        $session = $this->session([Fixtures::simpleTurn()]);

        $deltas = [];
        $session->onEvent(static function (Event $event) use (&$deltas): void {
            if ($event instanceof StepUpdateEvent && $event->textDelta !== null) {
                $deltas[] = $event->textDelta;
            }
        });

        $session->query('Say PONG');

        self::assertSame(['PONG.', "\n"], $deltas);
    }

    public function test_a_session_runs_one_turn_at_a_time(): void
    {
        $session = $this->session([Fixtures::simpleTurn(), Fixtures::resumedTurn()]);
        $session->stream('first');

        $this->expectException(\LogicException::class);

        $session->stream('second');
    }

    /** @param list<list<string>> $turns */
    private function session(array $turns, int $exitCode = 0): Session
    {
        return new Session(new ScriptedTransport($turns, $exitCode), new SessionOptions);
    }
}
