<?php

namespace App\Modules\Incidents\Enums;

enum IncidentResolution: string
{
    /** The check came back up on its own. */
    case Recovered = 'recovered';

    /** An operator closed it by hand. */
    case Manual = 'manual';

    /** The server it belongs to was archived. */
    case Archived = 'archived';
}
