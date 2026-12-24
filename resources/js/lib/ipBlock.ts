const toText = (value: number) =>
    [24, 16, 8, 0].map((shift) => (value >>> shift) & 255).join('.');

/**
 * What a block like "203.0.113.0/27" gives, or null while it is not a full,
 * correct block from /22 to /30. The server checks it again (SaveIpBlockRequest).
 */
export function describeBlock(cidr: string) {
    const parts = cidr
        .trim()
        .match(/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})\/(\d{2})$/)
        ?.slice(1)
        .map(Number);

    if (!parts) {
        return null;
    }

    const prefix = parts[4];
    const octets = parts.slice(0, 4);
    const start = octets.reduce((total, octet) => total * 256 + octet, 0);
    const size = 2 ** (32 - prefix);

    if (
        prefix < 22 ||
        prefix > 30 ||
        octets.some((octet) => octet > 255) ||
        start % size !== 0
    ) {
        return null;
    }

    // The first address is the network, the next the router's, the last the broadcast.
    return {
        count: size - 3,
        router: toText(start + 1),
        first: toText(start + 2),
        last: toText(start + size - 2),
    };
}
