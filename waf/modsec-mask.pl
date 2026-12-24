#!/usr/bin/perl
my $f = $ARGV[0] || '/var/log/apache2/modsec_audit.log';
open(my $out, '>>', $f) or die "cannot open $f";
select($out);
$| = 1;
my $k = '(?:[a-z0-9_]*password[a-z0-9_]*|[a-z0-9_]*pwd[a-z0-9_]*|[a-z0-9_]*pw[0-9]*|pass|op[0-9]*|np[0-9]*|gw[0-9]*)';
while (<STDIN>) {
  # JSON 본문: \"pw\":\"값\"
  s/("$k..:..)[^"]*(?=.")/$1****/gi;
  # 폼 본문: pw=값&...
  s/((?:^|[&"])$k=)[^&"]*/$1****/gi;
  print;
}
