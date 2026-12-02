<?php header("X-Leak: 1"); echo "half"; throw new RuntimeException("after output");
