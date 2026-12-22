<?php
declare(strict_types=1);

namespace Roundup\Profiles;

require_once __DIR__ . '/Configuration.php';

// One alias represents one mailbox. Legacy groups come from rules().
// This offline selector has no transport, state file or fallback path.
final readonly class OfflineRoutes
{
    private array $profiles;

    public function __construct(Configuration $snapshot, private array $legacyGroups)
    {
        $profiles = [];
        foreach ($snapshot->modes as $alias => $mode) {
            if ($mode === Mode::Profile) {
                if (isset($legacyGroups[strtoupper($alias)])) {
                    throw new ConfigError('Conflicting mailbox engines');
                }
                $profiles[$alias] = new ProfileRun($alias, $snapshot->mailbox($alias),
                    $snapshot->deliveryPlans[$alias] ?? null);
            }
        }
        $this->profiles = $profiles;
    }

    public function mode(string $alias): Mode
    {
        return isset($this->profiles[strtolower($alias)]) ? Mode::Profile : Mode::Legacy;
    }

    public function profile(string $alias): ProfileRun
    {
        return $this->profiles[strtolower($alias)] ?? throw new ConfigError('Profile engine inactive');
    }

    public function legacy(string $alias, string $folder): array
    {
        if ($this->mode($alias) !== Mode::Legacy) {
            throw new ConfigError('Legacy engine inactive');
        }
        return $this->legacyGroups[strtoupper($alias)][$folder] ?? throw new ConfigError('Unknown legacy source');
    }
}

final readonly class ProfileRun
{
    public string $revision;

    public function __construct(string $alias, private MailboxPolicy $policy, ?array $plan)
    {
        // Conservative snapshot identity. Even order-only changes may stop recovery.
        $this->revision = hash('sha256', json_encode([
            'profile-v1', strtolower($alias), $policy, $plan, PHP_VERSION, PCRE_VERSION,
            defined('INTL_ICU_VERSION') ? INTL_ICU_VERSION : null, extension_loaded('mbstring'),
        ], JSON_THROW_ON_ERROR));
    }

    public function evaluate(string $headers): Decision
    {
        return (new Engine())->evaluate($this->policy, $headers);
    }
}

// One simulated INBOX stream. The cursor is a hypothetical completed prefix.
// No external writes or transport callbacks. A pending delivery is never replayed.
final class UidSimulation
{
    private ?int $blocked = null;
    private ?string $revision = null;
    private ?string $headerHash = null;
    private bool $pending = false;

    public function __construct(private readonly int $validity, private int $cursor = 0)
    {
        if ($validity < 1 || $cursor < 0) {
            throw new \InvalidArgumentException('Invalid stream');
        }
    }

    public function cursor(): int
    {
        return $this->cursor;
    }

    /** @param array<int,string> $headers Complete outstanding UID snapshot in ascending order. */
    public function scan(ProfileRun $run, int $validity, array $headers): array
    {
        if ($validity !== $this->validity) {
            return ['review/uidvalidity'];
        }
        if ($this->revision !== null && $this->revision !== $run->revision) {
            return ['review/policy-changed'];
        }
        if ($this->blocked !== null) {
            return [$this->blocked => $this->pending ? 'review/pending-delivery' : 'review/operator-required'];
        }
        $last = 0;
        foreach ($headers as $uid => $raw) {
            if (!is_int($uid) || $uid <= $last || !is_string($raw)) {
                return ['review/uid-order'];
            }
            $last = $uid;
        }
        $results = [];
        $this->revision = $run->revision;
        foreach ($headers as $uid => $raw) {
            if ($uid <= $this->cursor) {
                continue;
            }
            $decision = $run->evaluate($raw);
            $results[$uid] = $decision->action->value . '/' . $decision->reason;
            if ($decision->action !== Action::Inbox) {
                $this->blocked = $uid;
                $this->pending = $decision->action === Action::Spam;
                $this->headerHash = hash('sha256', $raw);
                break;
            }
            $this->cursor = $uid;
        }
        return $results;
    }

    // Explicit, operator-confirmed leave-in-place only. Never resolves a delivery.
    public function confirmLeave(ProfileRun $run, int $validity, int $uid, string $raw): void
    {
        if ($this->pending || $this->blocked !== $uid || $this->validity !== $validity
            || $this->revision !== $run->revision || $this->headerHash !== hash('sha256', $raw)) {
            throw new \LogicException('Resolution mismatch');
        }
        $this->cursor = $uid;
        $this->blocked = $this->headerHash = null;
    }
}
