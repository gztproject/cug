# Releases

A version tag builds the image and puts it in the GitHub registry, `ghcr.io/gztproject/cug`. The kind of version decides which **channels** move to it. A server follows one channel, so it only gets what it asked for.

| Tag you push | Example | Image tags that move |
|---|---|---|
| Release | `v1.2.3` | `1.2.3`, `1.2`, `1`, `latest`, `rc`, `beta` |
| Release candidate | `v1.2.3-rc.1` | `1.2.3-rc.1`, `rc`, `beta` |
| Beta | `v1.2.3-beta.1` | `1.2.3-beta.1`, `beta` |
| Development | `v1.2.3-dev.1` | `1.2.3-dev.1`, `dev` |

Anything else, such as `v1.2.3-test.1`, gets only its exact tag and moves no channel. A tag that isn't a version is refused.

The rules are in [scripts/image-tags.sh](../scripts/image-tags.sh), and `scripts/check.sh` tests them. To see what a tag would do without pushing it:

```bash
scripts/image-tags.sh v1.2.3-rc.1 ghcr.io/gztproject/cug
```

## Make a release

1. Write what changed in [CHANGELOG.md](../CHANGELOG.md) and commit it.
2. Tag that commit and push the tag:

   ```bash
   git tag -a v1.0.0-rc.1 -m "CUG 1.0.0-rc.1"
   ```

   ```bash
   git push origin v1.0.0-rc.1
   ```

3. The *Publish* workflow runs all the checks and builds the image only if they pass.

   If it fails for a reason outside the code, such as a server that didn't answer, run its failed jobs again on GitHub. The tag can stay.

**Channels follow the last tag you push, not the highest version.** A fix for an older version (`v1.0.1` after `v1.1.0`), or a candidate for 1.0 after a beta of 1.1, moves its channels back to the older version. A server on that channel would then run an older version on newer tables. In that case, change the servers to a fixed version first.

## Try a version on a testing version first

With two installations, a [testing version](../README.md#a-testing-version) and the real one, let each follow its own channel:

| Installation | `CUG_IMAGE` | Gets |
|---|---|---|
| Testing | `ghcr.io/gztproject/cug:beta` | every beta, candidate and release |
| Real | `ghcr.io/gztproject/cug:latest` | releases only |

A change then goes out in two steps:

1. Tag a beta, such as `v1.3.0-beta.1`, and update the testing version. That shows that the image is published, that it starts and that it updates the tables. Use a bigger change there for a while.
2. When it holds, tag the release, `v1.3.0`, on the commit that was tried or on one that only adds to the changelog. Update the testing version once more, because a release moves `beta` too, and the real installation after it.

The release is built again from the source. It is the same code as the beta, but not the same image, which is why the testing version goes first again.

No installation gets a new version by itself, so the channel only decides what the next `docker compose pull` brings. The testing version is then always as new as the real one or newer, which is what [copying the content](../README.md#a-second-installation-with-the-same-content) of the real one into it needs.

## Run a published image

Set the channel or a fixed version in `.env`:

```ini
CUG_IMAGE=ghcr.io/gztproject/cug:latest
```

The first image that GitHub publishes is private. Either make the package public in its settings, or sign the server in with a token that has only `read:packages`:

```bash
docker login ghcr.io
```

From then on, an update is: back up, get the new `compose.yaml` with `git pull`, pull the image, start. The README has the [commands](../README.md#update). The app updates its tables when it starts, but no server gets a new version by itself.

To go back, set the older fixed version and restore the backup from before the update, because older code may not fit newer tables.
