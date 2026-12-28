<?php

namespace Src;

class Helpers {
	public static function check_content_type() {
		if (array_key_exists ("CONTENT_TYPE", $_SERVER) && $_SERVER['CONTENT_TYPE'] == "application/json") {
			return true;
		} else {
			$response['status_code_header'] = 'HTTP/1.1 415 Unsupported Media Type';
			$response['body'] = json_encode (array ("status" => "Invalid content type, expected JSON"));
			return $response;
		}
	}

	public static function is_valid_connectivity_target($target) {
		if (!is_string($target) || $target === '' || strlen($target) > 253) {
			return false;
		}

		if (filter_var($target, FILTER_VALIDATE_IP) !== false) {
			return filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
		}

		// Accept DNS hostnames only: no URL schemes, ports, options, or shell syntax.
		if (preg_match('/\\A[0-9.]+\\z/D', $target)) {
			return false;
		}

		$labels = explode('.', $target);
		foreach ($labels as $label) {
			if (strlen($label) < 1 || strlen($label) > 63 ||
				!preg_match('/\\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\\z/iD', $label)) {
				return false;
			}
		}
		return true;
	}

	public static function check_connectivity($target) {
		if (!self::is_valid_connectivity_target($target)) {
			return false;
		}

		$addresses = filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
			? array($target)
			: @gethostbynamel($target);
		if (!is_array($addresses) || count($addresses) === 0) {
			return false;
		}

		// Only probe globally routable IPv4 addresses, and connect to the resolved
		// address directly so a DNS change cannot redirect the connection afterward.
		foreach ($addresses as $address) {
			if (filter_var($address, FILTER_VALIDATE_IP,
				FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
				return false;
			}
		}

		$socket = @stream_socket_client(
			'tcp://' . $addresses[0] . ':80',
			$errorCode,
			$errorMessage,
			3,
			STREAM_CLIENT_CONNECT
		);
		if ($socket === false) {
			return false;
		}

		fclose($socket);
		return true;
	}
}
