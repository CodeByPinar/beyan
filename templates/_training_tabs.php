<?php $on ??= ''; ?>
<nav class="tabs">
  <a href="/training"<?= $on === 'matrix' ? ' class="on"' : '' ?>>Eğitim matrisi</a>
  <a href="/trainings"<?= $on === 'trainings' ? ' class="on"' : '' ?>>Eğitimler</a>
  <a href="/people"<?= $on === 'people' ? ' class="on"' : '' ?>>Personel</a>
  <a href="/acks"<?= $on === 'acks' ? ' class="on"' : '' ?>>Politika onayları</a>
</nav>
