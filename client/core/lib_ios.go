//go:build ios

package core

import (
	"net"
	"runtime/debug"
)

func updateSystemDNS(addr []string) {}

func shouldBlockConnection() bool { return false } // no fd-pressure probe on iOS

func tunProtect(callbacks TunCallbacks) func(int) bool {
	if callbacks == nil {
		return func(int) bool { return true } // expected to bypass the tunnel; unverified
	}
	return callbacks.Protect
}

func resolveUid(callbacks TunCallbacks, protocol int, source, target net.Addr) int {
	return callbacks.ResolveUid(protocol, source.String(), target.String())
}

// The packet tunnel extension lives under a jetsam limit far below what
// the Go runtime assumes (about 50 MB total footprint). Without a soft
// memory limit the heap doubles past it while the config loads and the
// system kills the extension mid-setup: the tunnel stays in connecting
// and no error ever reaches the app.
func init() {
	debug.SetMemoryLimit(32 << 20)
	debug.SetGCPercent(25)
}
