<?php
// Decorative layers are separate from the still artwork and collapse to a
// static, printable composition without JavaScript or with reduced motion.
?>
<div class="hud" aria-hidden="true">
    <div class="sky-bloom"></div>
    <div class="sky-dust">
        <i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i>
    </div>
    <div class="horizon">
        <svg class="current far" viewBox="0 0 940 200" preserveAspectRatio="none" fill="none">
            <defs>
                <linearGradient id="ribbon" x1="0" y1="0" x2="1" y2=".06">
                    <stop stop-color="var(--aqua)"/>
                    <stop offset=".35" stop-color="var(--sky-tone)"/>
                    <stop offset=".67" stop-color="var(--sky-iris)"/>
                    <stop offset="1" stop-color="var(--pink)" stop-opacity="0"/>
                </linearGradient>
                <linearGradient id="mist" x1="0" y1="0" x2="0" y2="1">
                    <stop stop-color="var(--aqua)" stop-opacity=".32"/>
                    <stop offset="1" stop-color="var(--aqua)" stop-opacity="0"/>
                </linearGradient>
                <path id="swell" pathLength="100" d="M-75 32 C145 230 331 -23 618 101 Q815 179 1015 6"/>
                <path id="tide" pathLength="100" d="M-75 10 C233 43 287 209 558 102 S815 -4 1015 113"/>
            </defs>
            <path d="M-75 32 C145 230 331 -23 618 101 Q815 179 1015 6 V228 H-75Z" fill="url(#mist)"/>
            <use href="#swell" stroke="var(--sky-light)" stroke-width="2"/>
            <use href="#swell" class="trace-spark" stroke="var(--sky-light)" stroke-width="5" stroke-dasharray=".35 102"/>
            <g stroke="url(#ribbon)" stroke-width=".9">
                <?php for ($j=1; $j<=10; $j++): ?>
                    <path d="M-75 <?= 32+5*$j ?> C145 <?= 230-8*$j ?> 331 <?= -23+10*$j ?> 618 <?= 101+3*$j ?> Q815 <?= 179-7*$j ?> 1015 <?= 6-4*$j ?>"/>
                <?php endfor ?>
            </g>
        </svg>
        <svg class="current near" viewBox="0 0 940 200" preserveAspectRatio="none" fill="none">
            <path d="M-75 10 C233 43 287 209 558 102 S815 -4 1015 113 L1015 181 C690 -31 592 186 390 125 S68 99 -75 125 Z" fill="url(#ribbon)" opacity=".13"/>
            <use href="#tide" stroke="url(#ribbon)" stroke-width="1.6"/>
            <use href="#tide" class="trace-spark" stroke="var(--sky-light)" stroke-width="3.6" stroke-dasharray="5 102"/>
            <g stroke="var(--sky-light)">
                <?php for ($j=1; $j<=6; $j++): ?>
                    <path d="M-75 <?= 10+9*$j ?> C233 <?= 43+2*$j ?> 287 <?= 209-8*$j ?> 558 <?= 102+2*$j ?> S815 <?= -4+8*$j ?> 1015 <?= 113-4*$j ?>"/>
                <?php endfor ?>
            </g>
        </svg>
    </div>
    <i></i><i></i><i></i><i></i>
    <svg class="circuit" viewBox="0 0 286 25" fill="none">
        <path d="M1 24L22 3H144L158 17H267" stroke="currentColor" stroke-width="1.5"/>
        <path class="circuit-light" pathLength="100" d="M1 24L22 3H144L158 17H267" stroke="var(--aqua)" stroke-dasharray="12 100" stroke-width="2"/>
        <circle cx="271" cy="17" r="3.6" fill="var(--paper)" stroke="var(--aqua)" stroke-width="1.5"/>
        <path d="M22 0L25.2 3L22 6L18.8 3Z" fill="currentColor"/>
    </svg>
</div>
