# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4), then **v0.2** (the **v0.2** additions in SPEC §7, features F10 and F11). v0.2 issues do not wait for a v0.1 release. The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**v0.2 build order:** after the v0.1 milestones: F11 first (text and one test, no dependency); then F10: `Cli\NetworkRunner` (SPEC §9 component 18) with its tests, then the `--network` flag on `Cli\Command`, then the large-network measurement (SPEC §15.8). No v0.2 item changes uninstall or adds stored data.

**Next:** feedback from the first users, then the items of SPEC §7 that wait for Mike's decision, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
