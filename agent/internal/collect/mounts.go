package collect

import "strings"

// realFS : systèmes de fichiers sur disque (on ignore tmpfs, overlay, proc, squashfs des snaps…).
var realFS = map[string]bool{
	"ext2": true, "ext3": true, "ext4": true, "xfs": true, "btrfs": true, "zfs": true,
	"f2fs": true, "jfs": true, "reiserfs": true, "vfat": true, "exfat": true, "ntfs3": true,
}

// DiskUsage : occupation d'une partition (même formule que df).
type DiskUsage struct {
	UsedPct    float64
	UsedBytes  uint64
	TotalBytes uint64
	InodesPct  float64
}

// Mount est un point de montage à surveiller.
type Mount struct {
	Device string
	Path   string
	FSType string
}

// ParseMounts lit /proc/self/mounts : une entrée par périphérique réel (les montages bind sont ignorés).
func ParseMounts(data string) []Mount {
	var out []Mount
	seen := map[string]bool{}
	for _, line := range strings.Split(data, "\n") {
		f := strings.Fields(line)
		if len(f) < 3 || !realFS[f[2]] || seen[f[0]] {
			continue
		}
		path := unescapeMount(f[1])
		if strings.HasPrefix(path, "/snap/") || strings.HasPrefix(path, "/var/lib/docker/") || strings.HasPrefix(path, "/run/") {
			continue
		}
		seen[f[0]] = true
		out = append(out, Mount{Device: f[0], Path: path, FSType: f[2]})
	}
	return out
}

// unescapeMount décode les espaces (\040) et tabulations (\011) échappés par le noyau.
func unescapeMount(p string) string {
	return strings.NewReplacer(`\040`, " ", `\011`, "\t", `\134`, `\`).Replace(p)
}
