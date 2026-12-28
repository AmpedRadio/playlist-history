# Security policy

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Use **Report a vulnerability** on this repository's Security tab. Only the maintainers can see the report. Include what you did, what happened, and which version you used.

## Supported versions

Only the newest release gets security fixes.

## Using it safely

- Names come from outside sources. Escape them before you show them on a page.
- Original messages can hold more than the song, such as sponsor names. Do not show `payload` to visitors.
- This package does not check who sends a report. Do that before you call `record()`, or read a message that was sent to you. The page of each source in [docs](docs/README.md) says what it offers for that.
- Limit how often visitors can search, and let them search a limited number of days. A search for words that were never played looks through everything in that time.
- Limit how large a request may be before you give it to a reader. The readers refuse messages of more than 1,000,000 bytes, but by then the whole request is in memory.
- When you pass your own HTTP client, it needs a time limit and a size limit, and may not follow redirects. The built-in one has all of these.
- The hosts that you list for a stream are trusted by their name. List only hosts of companies that you trust, because whoever controls the name decides which computer it leads to.
- Do not let visitors choose the server for a source, or they can make your server connect to others inside your network.
