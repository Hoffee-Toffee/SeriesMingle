<?php

namespace App\Services;

class ColorGeneratorService
{
    /**
     * Port of client/functions/generateColors.ts
     *
     * Generates an array of `n` hue values, spread across the visible spectrum,
     * avoiding the 210–290 range (which clashes with the dark background).
     *
     * @return float[]|null
     */
    public function generate(int $n): ?array
    {
        if ($n <= 0) {
            return null;
        }

        $hues = [];

        for ($i = 0; $i < $n; $i++) {
            $hues[] = fmod(fmod($i * (280 / $n), 280) + 290, 360);
        }

        if ($n <= 2) {
            return $hues;
        }

        // maximizeSpread: reorder so adjacent hues in the output have maximum visual distance
        return $this->maximizeSpread($hues);
    }

    /** @param float[] $array */
    private function maximizeSpread(array $array): array
    {
        $n = count($array);
        $numGroups = (int) ceil(sqrt($n));

        usort($array, function ($a, $b) use ($array, $numGroups) {
            $ia = array_search($a, $array, true);
            $ib = array_search($b, $array, true);

            return ($ia % $numGroups) - ($ib % $numGroups);
        });

        return array_values($array);
    }
}
