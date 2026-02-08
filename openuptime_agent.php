<?php
#
#	OpenUptime Server Monitoring Agent (PHP)
#	version 1.6.0-php
#	Copyright 2024 @ OpenUptime
#	https://github.com/openuptime
#
#
#		DISCLAIMER OF WARRANTY
#
#	The Software is provided "AS IS" and "WITH ALL FAULTS," without warranty of any kind,
#	including without limitation the warranties of merchantability, fitness for a particular purpose and non-infringement.
#	OpenUptime makes no warranty that the Software is free of defects or is suitable for any particular purpose.
#	In no event shall OpenUptime be responsible for loss or damages arising from the installation or use of the Software,
#	including but not limited to any indirect, punitive, special, incidental or consequential damages of any character including,
#	without limitation, damages for loss of goodwill, work stoppage, computer failure or malfunction, or any and all other commercial damages or losses.
#	The entire risk as to the quality and performance of the Software is borne by you, the user.
#

// Agent Version (do not change)
$version = '1.6.0';

///////////////////////////
// Load Configuration    //
///////////////////////////

$configPath = dirname(__FILE__) . '/openuptime.cfg';
if (!file_exists($configPath)) {
	error_log("OpenUptime Agent: Configuration file not found at $configPath");
	exit(1);
}

$configLines = file($configPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$config = array();
foreach ($configLines as $line) {
	$line = trim($line);
	// Skip comments and empty lines
	if ($line === '' || $line[0] === '#') {
		continue;
	}
	$parts = explode('=', $line, 2);
	if (count($parts) === 2) {
		$key = trim($parts[0]);
		$value = trim($parts[1]);
		// Remove surrounding quotes if present
		if (strlen($value) >= 2 && $value[0] === '"' && $value[strlen($value) - 1] === '"') {
			$value = substr($value, 1, -1);
		}
		$config[$key] = $value;
	}
}

// Required configuration
$serverUuid = isset($config['OPENUPTIME_SERVER_UUID']) ? $config['OPENUPTIME_SERVER_UUID'] : '';
$reportingUrl = isset($config['OPENUPTIME_REPORTING_URL']) ? $config['OPENUPTIME_REPORTING_URL'] : '';
$apiKey = isset($config['OPENUPTIME_API_KEY']) ? $config['OPENUPTIME_API_KEY'] : '';
$inet = isset($config['NetworkInterface']) ? $config['NetworkInterface'] : '';
$debug = isset($config['DEBUG']) ? intval($config['DEBUG']) : 0;

// Validate required config
if (empty($serverUuid)) {
	error_log("OpenUptime Agent: OPENUPTIME_SERVER_UUID is not configured");
	exit(1);
}
if (empty($reportingUrl)) {
	error_log("OpenUptime Agent: OPENUPTIME_REPORTING_URL is not configured");
	exit(1);
}
if (empty($apiKey)) {
	error_log("OpenUptime Agent: OPENUPTIME_API_KEY is not configured");
	exit(1);
}

// Remove trailing slash from reporting URL
$reportingUrl = rtrim($reportingUrl, '/');

################################################
## CAUTION: Do not edit any of the code below ##
################################################
///////////////
// Functions //
///////////////

// Function used to fetch the network stats for one or all interfaces
function get_network_stats($interface) {

	// Get the network info
	$network = file('/proc/net/dev');

	if (empty($interface)) { // If no interface name specified by the user, get stats for all interfaces

		// Set initial values
		$rx = 0; $tx = 0;

		// Go through the available interfaces
		for ($i = 2; $i < count($network); $i++) {

			// Extract the stats
			$net = preg_split('/\s+/', $network[$i]);

			// Avoid loopback
			if ($net[1] !== 'lo:') {

				// Add up the stats
				$rx += $net[2]; $tx += $net[10];

			}

		}

		// Output
		return array($rx, $tx);

	} else { // Interface name specified, get stats just for this one

		// Find the specified interface name
		$net = find_in_array($interface, $network);

		// Extract the stats
		$net = preg_split('/\s+/', $net);

		// Output
		return array($net[2], $net[10]);

	}

}

// Function used to compare the two network stats samples
function get_network_usage($net1, $net2) {

	// Inbound Traffic
	$rx = $net2[0] - $net1[0];

	// Outbound Traffic
	$tx = $net2[1] - $net1[1];

	// Output
	return array($rx, $tx);

}

// Function used to parse RAM info
function intval_from_ram($needle, $subject) {

	// Extract the needed value
	$val = explode(":", find_in_array($needle, $subject));
	$val = intval($val[1]);

	// Output
	return $val;

}

// Function used to fetch CPU usage stats
function get_cpu_stats() {

	// Get the CPU stats
	$data = file('/proc/stat');

	// Initiate the cores array
	$cores = array();

	// Go through the CPU stats
	foreach ($data as $line) {

		// Locate all the available cores
		if (preg_match('/^cpu[0-9]/', $line)) {

			// Extract stats
			$info = explode(' ', $line);

			// Save stats to the cores array
			$cores[] = array('user' => $info[1], 'nice' => $info[2], 'sys' => $info[3], 'idle' => $info[4], 'iowait' => $info[5]);

		}

	}

	// Output
	return $cores;

}

// Function used to compare the two CPU stats samples
function get_cpu_usage($stat1, $stat2) {

	// Number of cores from both samples should match
	if (count($stat1) !== count($stat2)) { return false; }

	// Set initial values
	$total_idle = 0; $total_iowait = 0;

	// Go through all the cores
	for ($i = 0, $l = count($stat1); $i < $l; $i++) {

		// Initiate the difference array
		$dif = array();

		// Calculate the differences for this specific core
		$dif['user'] = $stat2[$i]['user'] - $stat1[$i]['user'];
		$dif['nice'] = $stat2[$i]['nice'] - $stat1[$i]['nice'];
		$dif['sys'] = $stat2[$i]['sys'] - $stat1[$i]['sys'];
		$dif['idle'] = $stat2[$i]['idle'] - $stat1[$i]['idle'];
		$dif['iowait'] = $stat2[$i]['iowait'] - $stat1[$i]['iowait'];

		// Sum up the total core usage
		$total = array_sum($dif);

		// Calculate this core's idle percentage
		$total_idle += (1000 * $dif['idle'] / $total) / 10;

		// Calculate this core's iowait percentage
		$total_iowait += (1000 * $dif['iowait'] / $total) / 10;

	}

	// Calculate the CPU Usage for all available cores
	$cpu_usage = round(100 - $total_idle / count($stat1), 2);

	// Calculate the IOWait for all the available cores
	$cpu_iowait = round($total_iowait / count($stat1), 2);

	// Output
	return array($cpu_usage, $cpu_iowait, count($stat1));

}

// Function used to find the array element that contains a given string
function find_in_array($needle, $subject) {

	// Go through all the array elements
	foreach ($subject as $key => $value) {

		// If the current element string contains what we need, output the element string
		if (stristr($value, $needle)) {

			// Output
			return $value;

		}

	}

}

// Function used to get the current timestamp in microseconds
function microtime_float() {

	// Get microtime
	list($usec, $sec) = explode(" ", microtime());

	// Output
	return ((float)$usec + (float)$sec);

}

// Function to POST JSON payload with retry logic (exponential backoff)
function post_metrics($url, $payload, $apiKey) {

	$jsonPayload = json_encode($payload);
	$retryDelays = array(5, 15, 45); // Exponential backoff delays in seconds
	$maxAttempts = 4; // 1 initial + 3 retries

	for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_POST, 1);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array(
			'Content-Type: application/json',
			'Authorization: Bearer ' . $apiKey,
		));
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
		curl_setopt($ch, CURLOPT_HEADER, 0);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);

		$response = curl_exec($ch);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlError = curl_error($ch);
		curl_close($ch);

		// Success (2xx response)
		if ($httpCode >= 200 && $httpCode < 300) {
			return array('success' => true, 'httpCode' => $httpCode, 'attempt' => $attempt);
		}

		// Client errors (4xx) should not be retried
		if ($httpCode >= 400 && $httpCode < 500) {
			return array('success' => false, 'httpCode' => $httpCode, 'error' => "HTTP $httpCode", 'attempt' => $attempt);
		}

		// If we have retries left, wait with exponential backoff
		if ($attempt < $maxAttempts) {
			$delay = $retryDelays[$attempt - 1];
			sleep($delay);
		}

	}

	// All retries exhausted
	$errorMsg = !empty($curlError) ? $curlError : "HTTP $httpCode";
	return array('success' => false, 'httpCode' => $httpCode, 'error' => $errorMsg, 'attempt' => $maxAttempts);

}

///////////////
// Functions //
///////////////

// Start time
$start = microtime_float();

// Get initial stats
$cpu1 = get_cpu_stats();
$net1 = get_network_stats($inet);

// Sleep until the next minute boundary
$sleep = 60 - intval(date('s'));
sleep($sleep);

// Get secondary stats
$cpu2 = get_cpu_stats();
$net2 = get_network_stats($inet);

// End time
$end = microtime_float();

// Calculate running time
$seconds = round($end - $start);

// Calculate Usage
$cpu = get_cpu_usage($cpu1, $cpu2);
$net = get_network_usage($net1, $net2);

// Operating System (plain string, no base64)
if (is_readable('/etc/lsb-release')) {
	$os = file('/etc/lsb-release');
	$os = explode('"', $os[3]);
	$os = $os[1];
} elseif (is_readable('/etc/debian_version')) {
	$os = "Debian " . trim(file_get_contents('/etc/debian_version'));
} elseif (is_readable('/etc/redhat-release')) {
	$os = trim(file_get_contents('/etc/redhat-release'));
} elseif (is_readable('/proc/sys/kernel/osrelease')) {
	$os = "Linux " . trim(file_get_contents('/proc/sys/kernel/osrelease'));
} else {
	$os = "Linux";
}

// Uptime
$uptime = intval(file_get_contents('/proc/uptime'));

// CPU Info
$cpu_info = file('/proc/cpuinfo');

// CPU Model (plain string, no base64)
$cpu_model = explode(": ", $cpu_info[4]);
$cpu_model = trim($cpu_model[1]);

// CPU Speed
$cpu_speed = explode(": ", $cpu_info[7]);
$cpu_speed = intval($cpu_speed[1]);

// CPU Cores
$cpu_cores = $cpu[2];

// CPU Usage
$cpu_usage = $cpu[0];

// CPU IOWAIT
$cpu_iowait = $cpu[1];

// RAM Info
$ram_info = file('/proc/meminfo');

// RAM Size (KB)
$ram_size = intval_from_ram('MemTotal', $ram_info);

// RAM Usage (%)
$ram_free = intval_from_ram('MemFree', $ram_info) + intval_from_ram('Buffers', $ram_info) + intval_from_ram('Cached', $ram_info);
$ram_usage = round(100 - (($ram_free * 100) / $ram_size), 2);

// Swap Size (KB)
$swap_size = intval_from_ram('SwapTotal', $ram_info);

if ($swap_size > 0) { // Server swap exists
	// Swap Usage (%)
	$swap_free = intval_from_ram('SwapFree', $ram_info);
	$swap_usage = round(100 - (($swap_free * 100) / $swap_size), 2);
} else { // Server does not have swap
	$swap_usage = 0;
}

// Disk Usage (plain values, no base64)
$disk_total = disk_total_space(dirname(__FILE__));
$disk_used = $disk_total - disk_free_space(dirname(__FILE__));
$disk_available = disk_free_space(dirname(__FILE__));
$disk_path_parts = explode("/", dirname(__FILE__));
$disk_mount = "/" . $disk_path_parts[1];

// Network Usage (bytes/sec)
$rx = round($net[0] / $seconds); // Incoming
$tx = round($net[1] / $seconds); // Outgoing

// Build the JSON payload matching the OpenUptime API schema
$payload = array(
	'serverUuid' => $serverUuid,
	'timestamp'  => date('c'), // ISO 8601 timestamp
	'cpu'        => $cpu_usage,
	'cpuIoWait'  => $cpu_iowait,
	'cpuModel'   => $cpu_model,
	'cpuCores'   => $cpu_cores,
	'cpuSpeed'   => $cpu_speed,
	'ramTotal'   => $ram_size,
	'ramUsage'   => $ram_usage,
	'ramSwapTotal' => $swap_size,
	'ramSwapUsage' => $swap_usage,
	'disks'      => array(
		array(
			'mount'     => $disk_mount,
			'fsType'    => 'unknown', // PHP cannot reliably detect filesystem type
			'total'     => intval($disk_total),
			'used'      => intval($disk_used),
			'available' => intval($disk_available),
		),
	),
	'nics'       => array(
		array(
			'interface' => !empty($inet) ? $inet : 'all',
			'rxBps'     => $rx,
			'txBps'     => $tx,
		),
	),
	'os'         => $os,
	'uptime'     => $uptime,
);

// Debug logging (only when enabled)
if ($debug) {
	$logPath = dirname(__FILE__) . '/openuptime_agent.log';
	file_put_contents($logPath, date('c') . " " . json_encode($payload, JSON_PRETTY_PRINT) . "\n", FILE_APPEND);
}

// Post the data to the OpenUptime platform with retry logic
$metricsUrl = $reportingUrl . '/api/metrics';
$result = post_metrics($metricsUrl, $payload, $apiKey);

if (!$result['success']) {
	error_log("OpenUptime Agent: Failed to submit metrics after " . $result['attempt'] . " attempt(s): " . $result['error']);
	exit(1);
}

?>
