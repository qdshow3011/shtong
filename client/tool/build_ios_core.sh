#!/usr/bin/env bash
# Builds core/mobile into ios/Frameworks/Mobile.xcframework with gomobile.
# macOS only: the iOS targets need Xcode's SDKs and clang.
set -euo pipefail

if [ "$(uname -s)" != "Darwin" ]; then
	echo "error: this script must run on macOS with Xcode installed; this host is $(uname -s), so no iOS framework was built." >&2
	exit 1
fi

script_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
client_dir=$(cd "$script_dir/.." && pwd)
core_dir="$client_dir/core"
output="$client_dir/ios/Frameworks/Mobile.xcframework"

for tool in go xcodebuild xcrun; do
	if ! command -v "$tool" >/dev/null 2>&1; then
		echo "error: $tool not found on PATH." >&2
		exit 1
	fi
done
if ! xcode-select -p >/dev/null 2>&1; then
	echo "error: no Xcode is selected; install Xcode and run xcode-select." >&2
	exit 1
fi
for sdk in iphoneos iphonesimulator; do
	if ! xcrun --sdk "$sdk" --show-sdk-path >/dev/null 2>&1; then
		echo "error: the $sdk SDK is not available in the selected Xcode." >&2
		exit 1
	fi
done
if [ ! -f "$client_dir/build_config.yaml" ]; then
	echo "error: $client_dir/build_config.yaml not found." >&2
	exit 1
fi

# The same build_config.yaml values the Android gomobile bind reads, so the
# two mobile cores carry the same tags, linker flags, and core version.
read_config() {
	sed -n "s/^$1: *//p" "$client_dir/build_config.yaml" | head -n 1 | tr -d '"'
}
tags=$(read_config tags)
go_ldflags=$(read_config go_ldflags)
core_version=$(read_config core_version)
if [ -z "$tags" ] || [ -z "$go_ldflags" ]; then
	echo "error: tags or go_ldflags missing from build_config.yaml." >&2
	exit 1
fi
ldflags="$go_ldflags"
if [ -n "$core_version" ]; then
	ldflags="$ldflags -X=github.com/metacubex/mihomo/constant.Version=$core_version"
fi

# gomobile and gobind come from the tool directives in core/go.mod, as on
# Android, so their version moves only with go.mod.
tools=$(mktemp -d)
trap 'rm -rf "$tools"' EXIT
(cd "$core_dir" && go build -o "$tools/" \
	golang.org/x/mobile/cmd/gomobile golang.org/x/mobile/cmd/gobind)

# gomobile links the library as the main package of a module it generates,
# whose go line is the toolchain's; hand it the GODEBUG defaults the go line
# of core/go.mod sets, as the Android bind does.
godebug=$(cd "$core_dir" && go list -f '{{.DefaultGODEBUG}}' ./cmd/core)
ldflags="$ldflags -X=runtime.godebugDefault=$godebug"

mkdir -p "$(dirname "$output")"
rm -rf "$output"
cd "$core_dir"
PATH="$tools:$PATH" "$tools/gomobile" bind \
	-trimpath \
	-target=ios,iossimulator \
	-tags="$tags" \
	-ldflags="$ldflags" \
	-o "$output" \
	./mobile

if [ ! -d "$output" ]; then
	echo "error: gomobile bind finished without producing $output." >&2
	exit 1
fi
echo "built $output"
