use strict;
use warnings;
use Socket qw(AF_INET6 SOCK_DGRAM inet_pton pack_sockaddr_in6);

my $source = inet_pton(AF_INET6, shift // '');
exit 2 unless defined $source;

for my $root ('2001:503:ba3e::2:30', '2801:1b8:10::b') {
    socket(my $socket, AF_INET6, SOCK_DGRAM, 0) or next;
    bind($socket, pack_sockaddr_in6(0, $source)) or exit 3;
    connect($socket, pack_sockaddr_in6(53, inet_pton(AF_INET6, $root))) or next;

    my $id = int(rand(65536));
    my $query = pack('n6 C n2', $id, 0, 1, 0, 0, 0, 0, 2, 1);
    send($socket, $query, 0) or next;
    my $readable = '';
    vec($readable, fileno($socket), 1) = 1;
    next unless select($readable, undef, undef, 2) > 0;
    recv($socket, my $response, 4096, 0) or next;
    next unless length($response) >= 12;
    my ($response_id, $flags, undef, $answers) = unpack('n4', $response);
    exit 0 if $response_id == $id && ($flags & 0x8000) && ($flags & 0x0400) && !($flags & 0x000f) && $answers > 0;
}

exit 1;
