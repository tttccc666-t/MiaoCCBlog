<?php
/** Local artwork for installations without an illustration cache. */
$compact = $key === 'avatar';
$disc = $key === 'rest';
$dark = $key === 'night';
$view = $compact ? '0 0 100 100' : ($disc ? '0 0 420 300' : '0 0 800 600');
$cyan = $dark ? '#43f7ed' : '#09baa9';
$blue = $dark ? '#a3a5ff' : '#457ae4';
?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="<?= $view ?>" fill="none">
  <defs>
    <linearGradient id="sound" x1="0" x2="1" y1="0" y2=".4">
      <stop stop-color="<?= $cyan ?>"/><stop offset=".53" stop-color="<?= $blue ?>"/><stop offset="1" stop-color="#ef83bf"/>
    </linearGradient>
    <radialGradient id="halo">
      <stop stop-color="<?= $dark ? '#452f7f' : '#d3c4ff' ?>"/>
      <stop offset="1" stop-color="#34cdda" stop-opacity="0"/>
    </radialGradient>
  </defs>
  <?php if ($compact): ?>
  <rect width="100" height="100" rx="32" fill="url(#sound)"/>
  <path d="M21 49v6m14-21v32m15-43v54m15-40v26m14-18v10" stroke="white" stroke-width="7" stroke-linecap="round"/>
  <?php elseif ($disc): ?>
  <g transform="translate(210 150)">
    <circle r="145" fill="url(#halo)"/>
    <circle r="112" fill="#cfecfb" stroke="#54bed7" stroke-width="2"/>
    <circle r="109" fill="url(#sound)" opacity=".61"/>
    <path fill="#fff" opacity=".52" d="M0 0L-108-12A109 109 0 0 1-38-102ZM0 0L108 12A109 109 0 0 1 38 102Z"/>
    <g stroke="#fff" opacity=".52">
      <?php for ($r=53;$r<=105;$r+=7): ?><circle r="<?= $r ?>"/><?php endfor ?>
    </g>
    <circle r="43" fill="#effeff"/>
    <circle r="36" fill="#e4f1ff" stroke="url(#sound)" stroke-width="2"/>
    <circle r="14" fill="url(#sound)"/>
    <circle r="7" fill="#fff"/>
    <g fill="url(#sound)">
      <path d="M-110-102Q-110-77-85-77Q-110-77-110-52Q-110-77-135-77Q-110-77-110-102Z"/>
      <path d="M111 46Q111 83 148 83Q111 83 111 120Q111 83 74 83Q111 83 111 46Z"/>
      <circle cx="144" cy="50" r="6"/><circle cx="-141" cy="-42" r="5"/>
    </g>
  </g>
  <?php else: ?>
  <g transform="translate(400 310)">
    <circle r="345" fill="url(#halo)"/>
    <g stroke="url(#sound)">
      <circle r="224" stroke-width="1.5" opacity=".45"/>
      <circle r="240" stroke-width="8" stroke-dasharray="1.3 7" opacity=".64"/>
      <circle r="259" stroke-width="3" stroke-dasharray="110 15 9 17 44 620"/>
      <circle r="192" stroke-width="3" stroke-dasharray="3 12" opacity=".5"/>
      <path d="M-340 0h680" stroke-width="1.5" stroke-dasharray="6 8"/>
      <?php
      $peaks = json_decode(file_get_contents(__DIR__.'/waves.json'), true, 8, JSON_THROW_ON_ERROR);
      foreach ([$peaks['leaf'], array_reverse($peaks['tick'])] as $index=>$levels):
          $path = '';
          foreach ($levels as $i=>$level) {
              $x = ($i-31.5)*9;
              $height = max(2, $level * ($index ? 1.1 : 1.5));
              $path .= "M$x -{$height}v" . $height*2;
          }
          ?>
      <path d="<?= $path ?>" stroke-linecap="round" stroke-width="<?= $index ? 4 : 6 ?>" opacity="<?= $index ? '.34' : '.96' ?>"/>
      <?php endforeach ?>
    </g>
    <g fill="url(#sound)"><circle cx="150" cy="-166" r="10"/><circle cx="-192" cy="134" r="6"/>
      <path d="M217 92q0 29 29 29-29 0-29 29 0-29-29-29 29 0 29-29M-224-195q0 19 19 19-19 0-19 19 0-19-19-19 19 0 19-19"/>
    </g>
  </g>
  <?php endif ?>
</svg>
