// Package platform holds the Android fd-pressure probe and the procfs socket
// owner lookup. Both are Android-only; other platforms get an empty package
// so cross-compiling the wrapper does not fail on a missing package.
package platform
