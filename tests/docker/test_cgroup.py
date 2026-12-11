#!/usr/bin/env python3
"""Mock cgroup-v1 layout tests. Does not require root or the NAS kernel."""
import pathlib
import re
import subprocess
import tempfile
import unittest

REPO = pathlib.Path(__file__).resolve().parents[2]
SCRIPT = REPO / 'apps/docker/daemon.sh'

def function(src, name):
    m = re.search(r'^' + re.escape(name) + r'\(\) \{\n.*?^\}', src, re.M | re.S)
    if not m:
        raise AssertionError(f'missing function {name}')
    return m.group(0)

class CgroupTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = SCRIPT.read_text()

    def run_case(self, layout, expected, setup_group=True, add_memory=True):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            mem = base / ('combined' if layout == 'combined' else 'memory')
            mem.mkdir()
            if add_memory:
                for name, value in [('memory.limit_in_bytes', '99999999'), ('memory.usage_in_bytes', '0')]:
                    (mem / name).write_text(value)
            group = mem / 'docker'
            if setup_group:
                group.mkdir()
                for name, value in [('tasks', ''), ('memory.limit_in_bytes', ''),
                                    ('memory.usage_in_bytes', '0'), ('memory.use_hierarchy', '0')]:
                    (group / name).write_text(value)
            mounts = base / 'mounts'
            opts = 'rw,cpu,memory' if layout == 'combined' else 'rw,memory'
            mounts.write_text(f'cgroup {mem} cgroup {opts} 0 0\n')
            src = self.source.replace('/proc/self/mounts', str(mounts))
            src = src.replace('/proc/meminfo', str(base / 'meminfo'))
            (base / 'meminfo').write_text('MemTotal: 2097152 kB\n')
            code = '\n'.join(function(src, n) for n in ('memory_cgroup_mount', 'set_docker_cgroup'))
            code += '\nlog() { :; }\ndocker_memory_percent() { echo 33; }\n'
            code += 'memory_cgroup_mount\nset_docker_cgroup\n'
            result = subprocess.run(['sh', '-c', code], text=True, capture_output=True)
            self.assertEqual(result.returncode, expected, result.stderr)
            if expected == 0:
                self.assertEqual(result.stdout.strip(), str(mem))
                self.assertEqual((group / 'memory.limit_in_bytes').read_text(), '692060K\n')
                self.assertEqual((group / 'memory.use_hierarchy').read_text(), '1\n')
                self.assertEqual((mem / 'memory.limit_in_bytes').read_text(), '99999999')

    def test_combined_cpu_memory(self):
        self.run_case('combined', 0)

    def test_separate_memory(self):
        self.run_case('separate', 0)

    def test_missing_memory_controller_files(self):
        self.run_case('combined', 1, add_memory=False)

    def test_missing_child_tasks_fails_closed(self):
        self.run_case('combined', 1, setup_group=False)

    def test_devices_mount_already_present(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            devices = base / 'devices'
            devices.mkdir()
            (devices / 'devices.list').write_text('a *:* rwm\n')
            mounts = base / 'mounts'
            mounts.write_text(f'cgroup {devices} cgroup rw,relatime,devices 0 0\n')
            src = self.source.replace('/proc/self/mounts', str(mounts))
            code = function(src, 'devices_cgroup_mount') + '\n'
            code += function(src, 'ensure_devices_cgroup_mount') + '\n'
            code += 'log() { :; }\n'
            code += 'mount() { exit 44; }\n'
            code += 'ensure_devices_cgroup_mount\n'
            result = subprocess.run(['sh', '-c', code], text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)

    def test_devices_mount_failure_fails_closed(self):
        with tempfile.TemporaryDirectory() as d:
            base = pathlib.Path(d)
            mounts = base / 'mounts'
            mounts.write_text('')
            src = self.source.replace('/proc/self/mounts', str(mounts))
            src = src.replace('/run/docker-cgroups/devices', str(base / 'devices'))
            code = function(src, 'devices_cgroup_mount') + '\n'
            code += function(src, 'ensure_devices_cgroup_mount') + '\n'
            code += 'log() { :; }\n'
            code += 'mount() { return 1; }\n'
            code += 'ensure_devices_cgroup_mount\n'
            result = subprocess.run(['sh', '-c', code], text=True, capture_output=True)
            self.assertNotEqual(result.returncode, 0)

    def test_devices_mount_checked_before_daemon_start(self):
        start = function(self.source, 'docker_start')
        self.assertIn('ensure_devices_cgroup_mount || return 1', start)
        self.assertNotIn('umount /sys/fs/cgroup', self.source)

    def test_no_systemwide_cgroup_unmount(self):
        self.assertNotIn('umount /sys/fs/cgroup', self.source)
        self.assertNotIn('/usr/sbin/cgroupfs-umount', self.source)

    def test_no_insecure_unlimited_start(self):
        start = function(self.source, 'docker_start')
        self.assertIn('set_docker_cgroup ||', start)
        self.assertIn('|| exit 1; shift; exec', start)
        self.assertIn('read -r pid rest < /proc/self/stat || exit 1', start)
        self.assertIn('echo "$pid" > "$1/tasks"', start)

if __name__ == '__main__':
    unittest.main()
