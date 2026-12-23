<?php
declare(strict_types=1);

namespace Roundup\Profiles;

// Only a trusted adapter may construct these from locally verified results.
// Never derive them from arbitrary Authentication-Results headers.
enum Authentication
{
    case AlignedPass;
    case AlignedFail;
    case Indeterminate;
}

final readonly class Evidence
{
    public function __construct(
        public ?string $subject = null,
        public ?string $content = null,
        public ?Authentication $authentication = null,
    ) {}
}

// true blocks, false continues, null requires review. No positive grants.
interface SubjectMatcher
{
    public function blocksSubject(string $subject): ?bool;
}

interface ContentMatcher
{
    public function blocksContent(string $content): ?bool;
}

interface AuthenticationRule
{
    public function blocksAuthentication(Authentication $authentication): ?bool;
}

interface OwnDomainRule
{
    public function blocksImpersonation(MailboxAddress $from, Authentication $authentication): ?bool;
}

interface SpamScorer
{
    public function score(MailboxAddress $from, Evidence $evidence): ?int;
}

// Programmatic opt-in only. No raw headers, message fetching or live configuration.
final readonly class AdditionalChecks
{
    public function __construct(
        private ?SubjectMatcher $subject = null,
        private ?ContentMatcher $content = null,
        private ?AuthenticationRule $authentication = null,
        private ?OwnDomainRule $ownDomain = null,
        private ?SpamScorer $scorer = null,
        private ?int $threshold = null,
    ) {
        if (($scorer === null) !== ($threshold === null) || ($threshold !== null && $threshold < 1)) {
            throw new \InvalidArgumentException('Scoring requires a positive threshold and a scorer');
        }
    }

    public function evaluate(MailboxAddress $from, Evidence $data): ?Decision
    {
        $auth = $data->authentication === Authentication::Indeterminate ? null : $data->authentication;
        foreach ([
            'authentication' => $this->authentication,
            'own-domain' => $this->ownDomain,
            'subject' => $this->subject,
            'content' => $this->content,
            'score' => $this->scorer,
        ] as $reason => $rule) {
            if ($rule === null) {
                continue;
            }
            try {
                $block = match ($reason) {
                    'authentication' => $auth === null ? null : $rule->blocksAuthentication($auth),
                    'own-domain' => $auth === null ? null : $rule->blocksImpersonation($from, $auth),
                    'subject' => $data->subject === null ? null : $rule->blocksSubject($data->subject),
                    'content' => $data->content === null ? null : $rule->blocksContent($data->content),
                    'score' => ($score = $rule->score($from, $data)) === null ? null : $score >= $this->threshold,
                };
            } catch (\Throwable) {
                $block = null;
            }
            if ($block === null) {
                return new Decision(Action::Review, "unavailable-$reason");
            }
            if ($block) {
                return new Decision(Action::Spam, $reason);
            }
        }
        return null;
    }
}
