# OpenUptime Server Monitoring Agent (PHP)

A lightweight PHP-based server monitoring agent for the [OpenUptime](https://github.com/openuptime) platform. Designed for shared hosting environments where shell access and background services are unavailable.

Forked from [HetrixTools PHP Agent](https://github.com/hetrixtools/agent-php).

## Overview

This agent collects basic system metrics from a Linux host and submits them to your self-hosted OpenUptime platform via a JSON API. It is intentionally minimal compared to the full Linux/macOS/Windows agents — it collects only core metrics using PHP and `/proc` filesystem access.

### Metrics Collected

- CPU usage (overall %) and IO wait (%)
- CPU model, speed (MHz), and core count
- RAM total (KB) and usage (%)
- Swap total (KB) and usage (%)
- Disk usage for the script's mount point (total, used, available in bytes)
- Network throughput (aggregate or single interface RX/TX in bytes/sec)
- Operating system name
- System uptime (seconds)

## Requirements

- PHP 5.4+ with cURL extension enabled
- Linux host with `/proc` filesystem access
- Network access to your OpenUptime platform

## Installation

1. Download the agent files to your server:

```bash
mkdir -p /path/to/openuptime
cd /path/to/openuptime
# Copy openuptime_agent.php and openuptime.cfg to this directory
```

2. Edit the configuration file:

```bash
nano openuptime.cfg
```

Set the following required values:

```ini
OPENUPTIME_SERVER_UUID="your-server-uuid-here"
OPENUPTIME_REPORTING_URL="https://uptime.example.com"
OPENUPTIME_API_KEY="your-api-key-here"
```

3. Set up a cron job to run the agent every minute:

```bash
crontab -e
```

Add the following line:

```
* * * * * php /path/to/openuptime/openuptime_agent.php > /dev/null 2>&1
```

## Configuration

All configuration is stored in `openuptime.cfg` in the same directory as the agent script.

| Parameter | Required | Default | Description |
|---|---|---|---|
| `OPENUPTIME_SERVER_UUID` | Yes | — | Server UUID from the OpenUptime dashboard |
| `OPENUPTIME_REPORTING_URL` | Yes | — | Base URL of your OpenUptime platform (e.g., `https://uptime.example.com`) |
| `OPENUPTIME_API_KEY` | Yes | — | Per-server API key for authentication |
| `NetworkInterface` | No | `""` (all) | Specific network interface to monitor (e.g., `eth0`). Leave empty to sum all interfaces. |
| `DEBUG` | No | `0` | Set to `1` to enable debug logging to `openuptime_agent.log` |

## How It Works

1. The agent reads configuration from `openuptime.cfg`
2. It takes an initial snapshot of CPU and network stats
3. It sleeps until the next minute boundary (~60 seconds)
4. It takes a second snapshot and computes deltas
5. It collects RAM, swap, disk, and OS information
6. It builds a JSON payload and POSTs it to `{REPORTING_URL}/api/metrics`
7. The API key is sent in the `Authorization: Bearer` header
8. On failure, it retries up to 3 times with exponential backoff (5s, 15s, 45s)

## JSON Payload Format

The agent sends a JSON payload matching the OpenUptime API schema:

```json
{
  "serverUuid": "your-server-uuid",
  "timestamp": "2024-01-01T00:00:00+00:00",
  "cpu": 45.2,
  "cpuIoWait": 1.5,
  "cpuModel": "Intel Xeon E5-2680 v4",
  "cpuCores": 4,
  "cpuSpeed": 3600,
  "ramTotal": 8388608,
  "ramUsage": 52.3,
  "ramSwapTotal": 2097152,
  "ramSwapUsage": 5.1,
  "disks": [
    { "mount": "/home", "fsType": "unknown", "total": 536870912000, "used": 107374182400, "available": 429496729600 }
  ],
  "nics": [
    { "interface": "all", "rxBps": 1048576, "txBps": 524288 }
  ],
  "os": "Ubuntu 22.04",
  "uptime": 864000
}

```

## Debugging

Enable debug mode in `openuptime.cfg`:

```ini
DEBUG=1
```

The agent will append timestamped JSON payloads to `openuptime_agent.log` in the script directory.

Check for errors in the system log:

```bash
grep "OpenUptime Agent" /var/log/syslog
```

## Web-Based Cron (Shared Hosting)

If your hosting provider offers a web-based cron service instead of shell cron access:

1. Place the agent files in a directory accessible by PHP
2. Create a simple trigger script (e.g., `run_agent.php`):

```php
<?php
// Prevent web access
if (php_sapi_name() !== 'cli' && !defined('CRON_TRIGGER')) {
    http_response_code(403);
    exit;
}
define('CRON_TRIGGER', true);
include __DIR__ . '/openuptime_agent.php';
```

3. Configure your hosting provider's cron to call this script every minute

## Limitations

This PHP agent is intentionally lightweight for shared hosting. It does not collect:

- CPU steal/user/system time breakdown
- Load averages
- RAM buffers/cache breakdown
- Per-mount disk usage (only the script's mount point)
- Disk inodes or IOPS
- Per-NIC network breakdown
- IPv4/IPv6 addresses
- Hostname, kernel version
- Temperature, services, RAID, drive health
- Port connections, running processes
- Custom variables, outgoing ping tests

For full monitoring capabilities, use the [Linux](../linux/), [macOS](../macos/), or [Windows](../windows/) agent instead.

## License

See [LICENSE](LICENSE) for details.
