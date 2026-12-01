<?php

namespace App\Support;

use Illuminate\Session\DatabaseSessionHandler;

/** Keep normal session behavior, but do not collect reporter IP/UA in the session table. */
class ReportPrivateSessionHandler extends DatabaseSessionHandler
{
    protected function ipAddress(): ?string
    {
        return $this->container?->bound('request') && $this->container->make('request')->routeIs('reports.*') ? null : parent::ipAddress();
    }

    protected function userAgent(): string
    {
        return $this->container?->bound('request') && $this->container->make('request')->routeIs('reports.*') ? '' : parent::userAgent();
    }
}
