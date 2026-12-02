<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

/**
 * Маркер: уведомление отправляется через очередь (БД или брокер), а не в запросе.
 * Для каждого канала создаётся отдельная задача, поэтому сбой одного канала не повторяет остальные.
 */
interface ShouldQueue {}
