<?php
// Enregistrement immédiat du service worker : les requêtes d'images passent par sw.js et le Cache Storage.
?>
<script>
(function(){try{if(!('serviceWorker'in navigator))return;navigator.serviceWorker.register('sw.js').catch(function(){});}catch(e){}})();
</script>
