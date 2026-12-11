# GatherPress ActivityPub

**Contributors:** andremenrath  
**Tags:** events, activitypub, fediverse, gatherpress  
**Donate link:** https://nlnet.nl/donating/  
**Requires at least:** 6.9  
**Tested up to:** 7.2  
**Requires PHP:** 8.1  
**Stable tag:** 1.0.0  
**License:** AGPL-3.0-only  
**License URI:** https://www.gnu.org/licenses/agpl-3.0.html  

Bring your [GatherPress](https://wordpress.org/plugins/gatherpress/) events to the Fediverse. This WordPress plugin builds on the [ActivityPub](https://wordpress.org/plugins/activitypub/) plugin, so people can discover your events and RSVP from compatible software without an account on your site.

> [!IMPORTANT]
> **Status:** Beta: Use it for public testing and providing feedback.

## Features

- **Federated events.** GatherPress events are published as ActivityStreams `Event` objects, following [FEP-8a8e](https://w3id.org/fep/8a8e), with start and end time, location and attendees.
- **Venues.** Venues are published as `Place` objects with address, coordinates, phone number and website, where set. Online events are of type `VirtualLocation`.
- **Topics.** Event topics are included as `Category` tags ([FEP-2fa1](https://fediverse.codeberg.page/fep/fep/2fa1/)).
- **Attendees Fediverse.** Remote users can join and leave events, see ([FEP-1cbd](https://fediverse.codeberg.page/fep/fep/1cbd/)).

## Configuration

RSVP via ActivityPub is enabled by default. You can turn it off with **Enable RSVP via ActivityPub** in the GatherPress settings, on the **ActivityPub** tab.

## How RSVPs (Attendance management) work

| Incoming activity  | Result                   |
|--------------------|--------------------------|
| `Join`             | Registers an Attendance  |
| `Leave`            | Withdraws the Attendance |
| `Undo` of a `Join` | Withdraws the Attendance |

The plugin answers a `Join` with `Accept` (attending), `TentativeReject` (waiting list) or `Reject`.

A `Join` with private visibility counts as an anonymous RSVP. It is ignored unless anonymous RSVPs are enabled for the event.

### Current limitations

- Guest counts in `Join` activities are not read yet.

## Federation

See [FEDERATION.md](FEDERATION.md) for the objects and activities this plugin supports.

## Contributing

Bug reports, translations and pull requests are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md). The source code and issue tracker are on [Codeberg](https://codeberg.org/Event-Federation/gatherpress-activitypub).

## Funding

This [project](https://nlnet.nl/project/WP-ActivityPub-polls/) was funded through the [NGI0 Commons Fund](https://nlnet.nl/commonsfund), a fund established by [NLnet](https://nlnet.nl) with financial support from the European Commission's [Next Generation Internet](https://ngi.eu) programme, under the aegis of DG Communications Networks, Content and Technology under grant agreement No [101135429](https://cordis.europa.eu/project/id/101135429). Additional funding is made available by the Swiss State Secretariat for Education, Research and Innovation (SERI).

## License

[AGPL-3.0](LICENSES/AGPL-3.0-only.txt) © André Menrath
