# Data files

`florida-zip-centres.csv` — Florida ZIP Code Tabulation Area centres (internal points),
from the US Census Bureau 2024 Gazetteer (`2024_Gaz_zcta_national.txt`, public domain).
Used to measure straight-line distance from the office to a delivery address.
Load with `php artisan zips:import`; re-run with a newer gazetteer file to refresh.
