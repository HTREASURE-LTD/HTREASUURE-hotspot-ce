set -e
R=$(cd "$(dirname "$0")/.." && pwd)
G=$(cd "$(dirname "$0")" && pwd); mkdir -p $G/html; ARGS=""
for md in 00_Executive_Summary/Executive_Feasibility_Report 03_Africa_Market_Research/Africa_Market_Research 03_Africa_Market_Research/Nigeria_Market_Research 04_Global_Market_Research/Global_Market_Research 06_Architecture/Proposed_System_Architecture 08_Commercial_Strategy/Commercialisation_Strategy 10_Security_and_Compliance/Security_and_Compliance_Report 16_Final_Recommendation/Final_Investment_Recommendation; do
  d=$(dirname $md); n=$(basename $md)
  (cd $R/$d && pandoc $n.md -f markdown -t html5 --standalone --embed-resources --css $G/report.css --metadata lang=en-GB -o $G/html/$n.html)
  ARGS="$ARGS $G/html/$n.html $R/$d/$n.pdf"
done
timeout 300 node $G/print.js $ARGS
