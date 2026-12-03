<?php
// Records and Appointments were two pages listing the same bookings.
// They are now one page (admin.php). This file only keeps old links/bookmarks working.
header("Location: admin.php?view=all", true, 301);
exit();
