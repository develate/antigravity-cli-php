<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Value;

/**
 * What the Antigravity CLI can and cannot be asked to do through this SDK.
 *
 * Capabilities describe the SDK interface. Individual commands can still
 * depend on the CLI version, host or account.
 */
enum Capability: string
{
    case OneShotRun = 'one_shot_run';
    case StreamingRun = 'streaming_run';
    case PersistentSession = 'persistent_session';
    case ResumeByConversationId = 'resume_by_conversation_id';
    case ModelSelection = 'model_selection';
    case AgentSelection = 'agent_selection';
    case ReasoningEffort = 'reasoning_effort';
    case StructuredOutput = 'structured_output';
    case AdditionalDirectories = 'additional_directories';
    /** The --sandbox flag is supported; active containment depends on the host. */
    case Sandbox = 'sandbox';
    case PermissionBypass = 'permission_bypass';
    case McpManagement = 'mcp_management';
    case PluginManagement = 'plugin_management';
    case RemoteControlDaemon = 'remote_control_daemon';
    case QuotaReport = 'quota_report';
    case Cancellation = 'cancellation';

    /**
     * Interactive-only: the CLI answers a permission prompt at its own
     * terminal, and headless runs deny instead of asking.
     */
    case InteractiveApproval = 'interactive_approval';
    /** No headless interface accepts image input. */
    case ImageInput = 'image_input';
    /** No headless interface forks or rewinds a conversation. */
    case ForkConversation = 'fork_conversation';
    case RewindConversation = 'rewind_conversation';
    /** Credential changes remain with the CLI. */
    case ManagedAuthentication = 'managed_authentication';

    public function isSupported(): bool
    {
        return !in_array($this, self::unsupported(), true);
    }

    /** @return list<self> */
    public static function unsupported(): array
    {
        return [
            self::InteractiveApproval,
            self::ImageInput,
            self::ForkConversation,
            self::RewindConversation,
            self::ManagedAuthentication,
        ];
    }

    /** @return list<self> */
    public static function supported(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $capability): bool => $capability->isSupported(),
        ));
    }

    /**
     * Why this capability is unavailable, for an error a caller can act on.
     */
    public function reason(): ?string
    {
        return match ($this) {
            self::InteractiveApproval => 'Antigravity answers permission prompts at its own terminal. A headless run denies what it cannot approve and reports it as a denied action.',
            self::ImageInput => 'The Antigravity CLI accepts no image input in print mode.',
            self::ForkConversation => 'The Antigravity CLI cannot fork a conversation; only resuming an existing one by id is supported.',
            self::RewindConversation => 'The Antigravity CLI cannot rewind a conversation.',
            self::ManagedAuthentication => 'The SDK leaves credential changes to the CLI. Use agy login or agy logout with CLI 1.5.28 or later.',
            default => null,
        };
    }
}
