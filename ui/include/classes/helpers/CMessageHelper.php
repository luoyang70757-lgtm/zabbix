<?php declare(strict_types = 0);
/*
** Copyright (C) 2001-2026 Zabbix SIA
**
** This program is free software: you can redistribute it and/or modify it under the terms of
** the GNU Affero General Public License as published by the Free Software Foundation, version 3.
**
** This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
** without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
** See the GNU Affero General Public License for more details.
**
** You should have received a copy of the GNU Affero General Public License along with this program.
** If not, see <https://www.gnu.org/licenses/>.
**/


/**
 * CMessageHelper - Zabbix 消息通知辅助类
 *
 * 管理页面级别的消息提示（成功、错误、警告），用于在页面间传递消息。
 * 支持三种消息类型：error（错误）、success（成功）、warning（警告）。
 * 支持消息调度机制（schedule messages）：先设置消息，在后续请求中恢复显示。
 * 包含重复消息检测功能。
 */
class CMessageHelper {

	public const MESSAGE_TYPE_ERROR   = 'error';
	public const MESSAGE_TYPE_SUCCESS = 'success';
	public const MESSAGE_TYPE_WARNING = 'warning';

	/** @var string 当前消息类型 */
	private static $type;
	/** @var string 消息标题 */
	private static $title;
	/** @var array 消息列表 */
	private static $messages = [];
	/** @var array 调度的消息（跨请求传递） */
	private static $schedule_messages = [];

	/**
	 * 获取所有消息。
	 */
	public static function getMessages(): array {
		return self::$messages;
	}

	/**
	 * 根据消息数组自动判断类型并添加消息。
	 */
	public static function addMessage(array $message): void {
		if ($message['type'] === self::MESSAGE_TYPE_SUCCESS) {
			self::addSuccess($message['message']);
		}
		elseif ($message['type'] === self::MESSAGE_TYPE_WARNING) {
			self::addWarning($message['message']);
		}
		else {
			self::addError($message['message'], $message['is_technical_error']);
		}
	}

	/**
	 * 添加错误消息。
	 */
	public static function addError(string $message, bool $is_technical_error = false): void {
		if (self::$type === null) {
			self::$type = self::MESSAGE_TYPE_ERROR;
		}

		self::$messages[] = [
			'type' => self::MESSAGE_TYPE_ERROR,
			'message' => $message,
			'is_technical_error' => $is_technical_error
		];
	}

	/**
	 * 添加成功消息。
	 */
	public static function addSuccess(string $message): void {
		self::$messages[] = [
			'type' => self::MESSAGE_TYPE_SUCCESS,
			'message' => $message
		];
	}

	/**
	 * 添加警告消息。
	 */
	public static function addWarning(string $message): void {
		self::$messages[] = [
			'type' => self::MESSAGE_TYPE_WARNING,
			'message' => $message
		];
	}

	public static function getTitle(): ?string { return self::$title; }
	public static function setErrorTitle(string $title): void { self::$type = self::MESSAGE_TYPE_ERROR; self::$title = $title; }
	public static function setSuccessTitle(string $title): void { self::$type = self::MESSAGE_TYPE_SUCCESS; self::$title = $title; }
	public static function setWarningTitle(string $title): void { self::$type = self::MESSAGE_TYPE_WARNING; self::$title = $title; }
	public static function getType(): ?string { return self::$type; }

	/**
	 * 清除所有消息和标题。
	 */
	public static function clear(): void {
		self::$type = null;
		self::$title = null;
		self::$messages = [];
	}

	/**
	 * 设置调度的消息（跨请求传递）。
	 */
	public static function setScheduleMessages(array $messages): void {
		self::$schedule_messages = $messages;
	}

	/**
	 * 恢复之前调度的消息，并与当前消息做去重检查。
	 */
	public static function restoreScheduleMessages(array $current_messages = []): void {
		if (self::$schedule_messages) {
			if (array_key_exists('success', self::$schedule_messages) && self::$schedule_messages['success']) {
				self::setSuccessTitle(self::$schedule_messages['success']);
			}

			if (array_key_exists('error', self::$schedule_messages) && self::$schedule_messages['error']) {
				self::setErrorTitle(self::$schedule_messages['error']);
			}

			if (array_key_exists('messages', self::$schedule_messages)) {
				foreach (self::$schedule_messages['messages'] as $message) {
					if (!self::checkDuplicates($message, $current_messages)) {
						continue;
					}

					self::addMessage($message);
				}
			}

			self::$schedule_messages = [];
		}
	}

	/**
	 * 检查消息是否与当前已显示消息重复（防止重复显示）。
	 */
	protected static function checkDuplicates(array $message, array $current_messages): bool {
		foreach ($current_messages as $known_messages) {
			foreach ($known_messages['messages'] as $known_message) {
				if (count(array_diff_assoc($known_message, $message)) === 0) {
					return false;
				}
			}
		}

		return true;
	}
}
