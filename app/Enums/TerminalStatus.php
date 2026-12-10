<?php

namespace App\Enums;

enum TerminalStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Stopped = 'stopped';
}
