<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Storage;

enum RecordKind: string
{
    case Profile = 'profile';
    case Account = 'account';
    case Capacity = 'capacity';
    case Journal = 'journal';
    case Reserve = 'reserve';
    case ReserveIndex = 'reserve_index';
    case Settlement = 'settlement';
    case Transfer = 'transfer';
    case Outbox = 'outbox';
    case Unique = 'unique';
    case Reconciliation = 'reconciliation';
    case OperationLog = 'operation_log';
    case Game = 'game';
}
