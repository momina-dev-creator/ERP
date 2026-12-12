<?php
/**
 * Dizoora ERP - Workspace Footer Component
 */
?>
        </main>
    </div>
</div>

<script>window.DIZOORA_CURRENCY = <?php echo json_encode(defined('APP_CURRENCY') ? APP_CURRENCY : 'PKR'); ?>;</script>
<script src="../assets/js/app.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/app.js'); ?>"></script>
<script src="../assets/js/charts.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/charts.js'); ?>"></script>
</body>
</html>
