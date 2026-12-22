<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            'Blazers & Suits' => ['Men Blazers', 'Tuxedos', 'Formal Suits'],
            'Cameras & Photography' => ['DSLR Cameras', 'Mirrorless Cameras', 'Lenses', 'Tripods & Gimbals'],
            'Laptops & Computers' => ['Business Laptops', 'Gaming Laptops', 'Monitors & Workstations'],
            'Furniture' => ['Office Chairs & Desks', 'Sofas & Living', 'Event Seating'],
            'Cars & Bikes' => ['Sedans & SUVs', 'Motorcycles', 'Scooters'],
            'Dresses & Accessories' => ['Designer Gowns', 'Ethnic Wear', 'Handbags & Jewelry'],
            'Event Equipment' => ['Sound Systems', 'Stage Lighting', 'Projectors & Screens'],
            'Sports Equipment' => ['Camping & Trekking', 'Cycling Gear', 'Water Sports'],
            'Electronics' => ['Drones', 'Gaming Consoles', 'Audio & Microphones'],
        ];

        $sort = 1;
        foreach ($catalog as $categoryName => $subs) {
            $category = Category::updateOrCreate(
                ['slug' => Str::slug($categoryName)],
                ['name' => $categoryName, 'sort_order' => $sort++, 'is_active' => true]
            );

            $subSort = 1;
            foreach ($subs as $subName) {
                Subcategory::updateOrCreate(
                    ['category_id' => $category->id, 'slug' => Str::slug($subName)],
                    ['name' => $subName, 'sort_order' => $subSort++, 'is_active' => true]
                );
            }
        }
    }
}
