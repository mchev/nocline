<?php

namespace App\Modules\Checks\Enums;

enum CheckType: string
{
    case Http = 'http';
    case Tcp = 'tcp';
    case Icmp = 'icmp';
    case Dns = 'dns';
    case Agent = 'agent';
    case HostResources = 'host_resources';
    case Heartbeat = 'heartbeat';
    case Service = 'service';
    case Container = 'container';

    /**
     * Types offered in check forms: services and containers are only created by the agent.
     *
     * @return list<string>
     */
    public static function selectable(?self $current = null): array
    {
        return array_values(array_map(
            fn (self $type) => $type->value,
            array_filter(self::cases(), fn (self $type) => ! $type->isHostWorkload() || $type === $current),
        ));
    }

    /**
     * Results arrive with the agent's pushes: the hub and probes never execute these checks.
     */
    public function isReportedByAgent(): bool
    {
        return in_array($this, [self::HostResources, self::Service, self::Container], true);
    }

    /**
     * Systemd services and Docker containers discovered by the agent on a server.
     */
    public function isHostWorkload(): bool
    {
        return $this === self::Service || $this === self::Container;
    }
}
