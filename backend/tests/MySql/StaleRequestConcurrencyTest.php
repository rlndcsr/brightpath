<?php

namespace Tests\MySql;

use App\Models\CoachOnboardingDraft;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Stale draft request worker scenarios (quickstart §3; T044; FR-109).
 */
class StaleRequestConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    public function test_two_concurrent_draft_saves_with_the_same_revision(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $base = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision, 'step' => 1];

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'save-draft', 'params' => $base + ['fields' => ['headline' => 'Laravel coach A']]],
            ['action' => 'save-draft', 'params' => $base + ['fields' => ['headline' => 'Laravel coach B']]],
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertCount(1, $refused);
        $this->assertAllRefusedWith(409, $refused);

        $fresh = $draft->fresh();
        $this->assertSame($draft->revision + 1, $fresh->revision, 'The revision advances exactly once.');
        $winner = $ok[0]['worker'] === 1 ? 'Laravel coach A' : 'Laravel coach B';
        $this->assertSame($winner, $fresh->data['headline'], "The committed data is the winner's.");
    }

    public function test_stale_save_against_a_replacement_draft(): void
    {
        // The holder discards the draft and creates its replacement in the held transaction; the stale save, carrying
        // the old draft ID and revision, is already waiting on the account lock.
        $user = $this->makeCompleteDraft();
        $old = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'discard-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $old->public_id,
                    'revision' => $old->revision]],
                ['action' => 'create-draft', 'params' => ['user_id' => $user->id]],
            ]],
            [['action' => 'save-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $old->public_id,
                'revision' => $old->revision, 'step' => 1, 'fields' => ['headline' => 'Stale headline']]]],
        );

        $save = $run['contenders'][0];
        $this->assertFalse($save['data']['ok']);
        $this->assertSame(409, $save['data']['code'], 'A save for the replaced draft is stale.');

        $replacement = CoachOnboardingDraft::query()->where('user_id', $user->id)->sole();
        $this->assertSame($run['holder']['data']['then'][1]['data']['draft_id'], $replacement->public_id);
        $this->assertNotSame($old->public_id, $replacement->public_id);
        $this->assertSame(1, $replacement->revision, 'The replacement draft is unchanged.');
        $this->assertNull($replacement->data['headline'] ?? null);
    }
}
