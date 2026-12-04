<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PREDEFINED = [
        'Communication and language',
        'Cognitive development',
        'Motor skills',
        'Social interaction',
        'Daily living skills',
        'Sensory learning',
    ];

    public function up(): void
    {
        Schema::create('activity_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255);
            $table->string('normalized_name', 255)->unique();
            $table->boolean('is_predefined')->default(false);
            $table->timestamps();
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->after('development_area')
                ->constrained('activity_categories')->nullOnDelete();
        });

        foreach (self::PREDEFINED as $name) {
            DB::table('activity_categories')->insert([
                'name' => $name,
                'normalized_name' => Str::lower(trim($name)),
                'is_predefined' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('activities')->select('development_area')->distinct()->whereNotNull('development_area')->where('development_area', '<>', '')
            ->orderBy('development_area')->pluck('development_area')->each(function (string $name): void {
                $normalized = Str::lower(trim($name));
                $categoryId = DB::table('activity_categories')->where('normalized_name', $normalized)->value('id');
                if (! $categoryId) {
                    $categoryId = DB::table('activity_categories')->insertGetId([
                        'name' => trim($name),
                        'normalized_name' => $normalized,
                        'is_predefined' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('activities')->where('development_area', $name)->update(['category_id' => $categoryId]);
            });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
        });
        Schema::dropIfExists('activity_categories');
    }
};
