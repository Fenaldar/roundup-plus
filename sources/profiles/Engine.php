<?php
declare(strict_types=1);

namespace Roundup\Profiles;

require_once __DIR__ . '/Sender.php';

enum Action: string
{
    case Inbox = 'inbox';
    case Spam = 'spam';
    case Review = 'review';
}

// Declaration order fixes priority independently of file or plugin order.
enum Stage: string
{
    case LocalBlock = 'local-blacklist';
    case CentralBlock = 'central-blacklist';
    case Brands = 'brands';
    case LocalAllow = 'local-whitelist';
    case CentralAllow = 'central-whitelist';
    case Suffix = 'suffix';

    public function action(): Action
    {
        return match ($this) {
            self::LocalBlock, self::CentralBlock, self::Brands => Action::Spam,
            self::LocalAllow, self::CentralAllow, self::Suffix => Action::Inbox,
        };
    }
}

final readonly class Profile
{
    public function __construct(
        public Action $default,
        /** @var list<Stage> */ public array $enabled,
        /** @var list<string> */ public array $suffixes,
        /** @var array<string,array{name:string,hosts:array,titles?:array,aliases?:array,confusables?:bool}> */ public array $brands,
        public bool $quotedMime = false,
        public bool $invisibleBrands = false,
    ) {}
}

final readonly class MailboxPolicy
{
    public function __construct(
        public Profile $profile,
        /** @var array<string,list<string>> */ public array $lists,
    ) {}
}

final readonly class Decision
{
    public function __construct(public Action $action, public string $reason) {}
}

final class DecisionReport
{
    public static function json(Decision $decision): string
    {
        return json_encode(['action' => $decision->action->value, 'reason' => $decision->reason],
            JSON_THROW_ON_ERROR);
    }
}

interface ListMatcher
{
    public function matches(MailboxAddress $sender, array $entries): bool;
}

// Loader and SenderParser have already canonicalized both sides.
final class NormalizedListMatcher implements ListMatcher
{
    public function matches(MailboxAddress $sender, array $entries): bool
    {
        return self::matchesHost($sender->domain, $entries, "address:$sender->local@$sender->domain");
    }

    public static function matchesHost(string $domain, array $entries, ?string $address = null): bool
    {
        $exact = "exact:$domain";
        foreach ($entries as $entry) {
            if ($entry === $address || $entry === $exact) {
                return true;
            }
            if (str_starts_with($entry, 'tree:')) {
                $root = substr($entry, 5);
                if ($domain === $root || str_ends_with($domain, '.' . $root)) {
                    return true;
                }
            }
        }
        return false;
    }
}

interface BrandDetector
{
    // A compatible host only clears suspicion. It never grants inbox access.
    public function impersonates(string $display, string $domain, array $brands): ?bool;
}

require_once __DIR__ . '/Brands.php';
require_once __DIR__ . '/AdditionalChecks.php';

final readonly class Engine
{
    public function __construct(
        private SenderParser $parser = new SenderParser(),
        private ?ListMatcher $lists = new NormalizedListMatcher(),
        private ?BrandDetector $brands = new DisplayBrandDetector(),
        private ?AdditionalChecks $checks = null,
    ) {}

    public function evaluate(MailboxPolicy $policy, string $headers, ?Evidence $evidence = null): Decision
    {
        try {
            $sender = $this->parser->parse($headers);
        } catch (InvalidSender $error) {
            $reason = $error->getMessage();
            $profile = $policy->profile;
            if (in_array(Stage::Brands, $profile->enabled, true) && $profile->brands
                && (($profile->quotedMime && $reason === 'invalid-quoted-text')
                    || ($profile->invisibleBrands && $reason === 'invalid-unicode'))) {
                try {
                    [$name, $domain, $signal] = $this->parser->brandComparison($headers, $profile);
                    if ($this->brands instanceof DisplayBrandDetector
                        && $this->brands->impersonates($name, $domain, $profile->brands, unique: true) === true) {
                        return new Decision(Action::Spam, 'brands-' . $signal);
                    }
                } catch (InvalidSender) {
                    // Preserve the strict diagnostic. No allow, list or default action here.
                }
            }
            return new Decision(Action::Review, $reason);
        }
        $profile = $policy->profile;
        foreach (Stage::cases() as $stage) {
            // Run once at the allow boundary, even when local allow is disabled.
            if ($stage === Stage::LocalAllow && $this->checks !== null) {
                $decision = $this->checks->evaluate($sender->mailbox(), $evidence ?? new Evidence());
                if ($decision !== null) {
                    return $decision;
                }
            }
            if (!in_array($stage, $profile->enabled, true)) {
                continue;
            }
            $match = match ($stage) {
                Stage::Suffix => self::suffix($sender->domain, $profile->suffixes),
                Stage::Brands => !$profile->brands ? false : $this->brands?->impersonates(
                    $sender->display, $sender->domain, $profile->brands),
                default => empty($policy->lists[$stage->value]) ? false :
                    $this->lists?->matches($sender->mailbox(), $policy->lists[$stage->value]),
            };
            if ($match === null) {
                return new Decision(Action::Review, 'unavailable-' . $stage->value);
            }
            if ($match) {
                return new Decision($stage->action(), $stage->value);
            }
        }
        return new Decision($profile->default, 'default');
    }

    private static function suffix(string $domain, array $suffixes): bool
    {
        foreach ($suffixes as $suffix) {
            if (str_ends_with($domain, '.' . $suffix)) {
                return true;
            }
        }
        return false;
    }
}
