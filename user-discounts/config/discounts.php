<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Discount Stacking Order
    |--------------------------------------------------------------------------
    |
    | Define the order in which discounts are applied.
    | Available strategies: 'highest_first', 'lowest_first', 'fixed_first'
    */
    'stacking_order' => 'highest_first',

    /*
    |--------------------------------------------------------------------------
    | Maximum Total Discount Percentage
    |--------------------------------------------------------------------------
    |
    | Cap the total stacked discount at this percentage (e.g., 50 = 50%).
    | Set to null for no cap.
    */
    'max_percentage_cap' => 75,

    /*
    |--------------------------------------------------------------------------
    | Rounding Mode
    |--------------------------------------------------------------------------
    |
    | How to round the final discounted amount.
    | Options: 'nearest' (default), 'up', 'down'
    */
    'rounding' => 'nearest',

    /*
    |--------------------------------------------------------------------------
    | Rounding Precision
    |--------------------------------------------------------------------------
    |
    | Number of decimal places for rounding.
    */
    'precision' => 2,

];