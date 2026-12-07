<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Promotion;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo seeders must not be run in production.');
        }

        DB::transaction(function (): void {
            $categories = [];
            foreach ($this->categories() as $data) {
                $categories[$data['slug']] = Category::query()->firstOrCreate(
                    ['slug' => $data['slug']],
                    [
                        'name' => $data['name'],
                        'description' => $data['description'],
                        'is_active' => true,
                    ],
                );
            }

            $stores = [];
            foreach ($this->stores() as $email => $data) {
                $seller = User::query()->where('email', $email)->firstOrFail();

                $stores[$email] = Store::query()->firstOrCreate(
                    ['owner_id' => $seller->id],
                    [
                        ...$data,
                        'owner_id' => $seller->id,
                    ],
                );
            }

            $products = [];
            foreach ($this->products() as $data) {
                $store = $stores[$data['seller']];
                $category = $categories[$data['category']];

                $product = Product::query()->firstOrCreate(
                    ['store_id' => $store->id, 'slug' => $data['slug']],
                    [
                        'category_id' => $category->id,
                        'name' => $data['name'],
                        'description' => $data['description'],
                        'price' => $data['price'],
                        'stock' => $data['stock'],
                        'weight_grams' => $data['weight_grams'],
                        'status' => Product::STATUS_ACTIVE,
                    ],
                );

                ProductImage::query()->firstOrCreate(
                    ['product_id' => $product->id, 'is_primary' => true],
                    [
                        'image' => '/images/producs/image_1.webp',
                        'alt_text' => $product->name,
                        'sort_order' => 0,
                        'created_at' => now(),
                    ],
                );

                $products[$data['slug']] = $product;
            }

            foreach ($this->addresses() as $email => $data) {
                $buyer = User::query()->where('email', $email)->firstOrFail();
                $buyer->addresses()->firstOrCreate(
                    ['label' => 'Alamat demo'],
                    [
                        ...$data,
                        'recipient_name' => trim($buyer->first_name.' '.$buyer->last_name),
                        'phone' => $buyer->phone ?? $data['phone'],
                        'is_default' => true,
                    ],
                );
            }

            foreach ($this->favorites() as $email => $slugs) {
                $buyer = User::query()->where('email', $email)->firstOrFail();
                foreach ($slugs as $slug) {
                    $buyer->favorites()->firstOrCreate(['product_id' => $products[$slug]->id]);
                }
            }

            Promotion::query()->firstOrCreate(
                ['title' => 'Kenali Produk Lokal'],
                [
                    'subtitle' => 'Pilihan dari toko UMKM',
                    'description' => 'Jelajahi makanan, kerajinan, dan produk lokal dari penjual Pasaraya.',
                    'image_url' => '/images/producs/image_1.webp',
                    'button_text' => 'Lihat produk',
                    'button_link' => '/products',
                    'status' => Promotion::STATUS_ACTIVE,
                    'starts_at' => null,
                    'ends_at' => null,
                    'sort_order' => 1,
                ],
            );
        });
    }

    /**
     * @return array<int, array{name: string, slug: string, description: string}>
     */
    private function categories(): array
    {
        return [
            ['name' => 'Makanan & Minuman', 'slug' => 'makanan-minuman', 'description' => 'Hidangan, bumbu, dan minuman buatan lokal.'],
            ['name' => 'Camilan', 'slug' => 'camilan', 'description' => 'Camilan rumahan dan kudapan khas daerah.'],
            ['name' => 'Busana Lokal', 'slug' => 'busana-lokal', 'description' => 'Busana dan kain dari pengrajin lokal.'],
            ['name' => 'Kerajinan Tangan', 'slug' => 'kerajinan-tangan', 'description' => 'Barang fungsional yang dibuat oleh perajin lokal.'],
            ['name' => 'Hasil Pertanian', 'slug' => 'hasil-pertanian', 'description' => 'Hasil kebun dan pertanian dari produsen lokal.'],
            ['name' => 'Perlengkapan Rumah', 'slug' => 'perlengkapan-rumah', 'description' => 'Perlengkapan rumah tangga dari usaha lokal.'],
        ];
    }

    /**
     * @return array<string, array{name: string, slug: string, description: string, phone: string, address: string, latitude: float, longitude: float, status: string}>
     */
    private function stores(): array
    {
        return [
            'seller@pasaraya.local' => [
                'name' => 'Toko Pasaraya',
                'slug' => 'toko-pasaraya',
                'description' => 'Produk pangan rumahan dan camilan khas Jawa Barat.',
                'phone' => '081200000201',
                'address' => 'Jl. Merdeka No. 24, Bandung, Jawa Barat',
                'latitude' => -6.914744,
                'longitude' => 107.609810,
                'status' => Store::STATUS_ACTIVE,
            ],
            'seller.batik@pasaraya.local' => [
                'name' => 'Batik Parahyangan',
                'slug' => 'batik-parahyangan',
                'description' => 'Kain batik dan kerajinan yang dibuat oleh perajin lokal.',
                'phone' => '081200000202',
                'address' => 'Jl. Cikutra No. 18, Bandung, Jawa Barat',
                'latitude' => -6.895600,
                'longitude' => 107.637800,
                'status' => Store::STATUS_ACTIVE,
            ],
            'seller.kopi@pasaraya.local' => [
                'name' => 'Kopi Lereng',
                'slug' => 'kopi-lereng',
                'description' => 'Kopi dan hasil kebun dari petani di sekitar Bandung.',
                'phone' => '081200000203',
                'address' => 'Jl. Raya Pangalengan No. 7, Bandung, Jawa Barat',
                'latitude' => -7.184400,
                'longitude' => 107.603400,
                'status' => Store::STATUS_ACTIVE,
            ],
            'seller.pending@pasaraya.local' => [
                'name' => 'Anyaman Rancaekek',
                'slug' => 'anyaman-rancaekek',
                'description' => 'Perlengkapan rumah dari bahan alam yang dianyam manual.',
                'phone' => '081200000204',
                'address' => 'Jl. Rancaekek No. 12, Bandung, Jawa Barat',
                'latitude' => -6.962100,
                'longitude' => 107.758700,
                'status' => Store::STATUS_PENDING,
            ],
        ];
    }

    /**
     * @return array<int, array{seller: string, category: string, name: string, slug: string, description: string, price: int, stock: int, weight_grams: int}>
     */
    private function products(): array
    {
        // Stock is the remaining quantity after the seeded active reservations and completed sales.
        return [
            ['seller' => 'seller@pasaraya.local', 'category' => 'camilan', 'name' => 'Keripik Tempe Bandung', 'slug' => 'keripik-tempe-bandung', 'description' => 'Keripik tempe tipis berbumbu, diproduksi dalam jumlah kecil di Bandung.', 'price' => 25000, 'stock' => 27, 'weight_grams' => 250],
            ['seller' => 'seller@pasaraya.local', 'category' => 'makanan-minuman', 'name' => 'Sambal Roa Rumahan', 'slug' => 'sambal-roa-rumahan', 'description' => 'Sambal roa rumahan dalam kemasan 180 gram.', 'price' => 45000, 'stock' => 28, 'weight_grams' => 250],
            ['seller' => 'seller@pasaraya.local', 'category' => 'camilan', 'name' => 'Sale Pisang Cijerah', 'slug' => 'sale-pisang-cijerah', 'description' => 'Sale pisang kering dengan rasa manis alami, dibuat oleh usaha rumahan.', 'price' => 35000, 'stock' => 27, 'weight_grams' => 300],
            ['seller' => 'seller@pasaraya.local', 'category' => 'makanan-minuman', 'name' => 'Dodol Garut Klasik', 'slug' => 'dodol-garut-klasik', 'description' => 'Dodol berbahan ketan dan gula aren, dikemas untuk oleh-oleh.', 'price' => 55000, 'stock' => 24, 'weight_grams' => 500],
            ['seller' => 'seller.batik@pasaraya.local', 'category' => 'busana-lokal', 'name' => 'Kain Batik Cap Parahyangan', 'slug' => 'kain-batik-cap', 'description' => 'Kain katun bermotif batik cap yang dikerjakan oleh perajin Bandung.', 'price' => 185000, 'stock' => 29, 'weight_grams' => 450],
            ['seller' => 'seller.batik@pasaraya.local', 'category' => 'kerajinan-tangan', 'name' => 'Tas Anyaman Bambu', 'slug' => 'tas-anyaman-bambu', 'description' => 'Tas anyaman bambu ringan buatan pengrajin lokal.', 'price' => 125000, 'stock' => 29, 'weight_grams' => 600],
            ['seller' => 'seller.batik@pasaraya.local', 'category' => 'busana-lokal', 'name' => 'Kain Lurik Tenun Lokal', 'slug' => 'kain-lurik-tenun', 'description' => 'Kain lurik tenun untuk pakaian dan kebutuhan rumah.', 'price' => 160000, 'stock' => 20, 'weight_grams' => 500],
            ['seller' => 'seller.batik@pasaraya.local', 'category' => 'kerajinan-tangan', 'name' => 'Dompet Anyaman Pandan', 'slug' => 'dompet-anyaman-pandan', 'description' => 'Dompet kecil dari anyaman pandan, dirapikan dan dijahit secara manual.', 'price' => 65000, 'stock' => 20, 'weight_grams' => 180],
            ['seller' => 'seller.batik@pasaraya.local', 'category' => 'perlengkapan-rumah', 'name' => 'Tempat Tisu Anyaman Bambu', 'slug' => 'tempat-tisu-anyaman-bambu', 'description' => 'Tempat tisu anyaman bambu buatan perajin lokal untuk melengkapi ruang keluarga.', 'price' => 68000, 'stock' => 20, 'weight_grams' => 350],
            ['seller' => 'seller.kopi@pasaraya.local', 'category' => 'makanan-minuman', 'name' => 'Kopi Arabika Gunung Puntang', 'slug' => 'kopi-arabika-puntang', 'description' => 'Biji kopi arabika dari kawasan Gunung Puntang, kemasan 250 gram.', 'price' => 78000, 'stock' => 26, 'weight_grams' => 300],
            ['seller' => 'seller.kopi@pasaraya.local', 'category' => 'makanan-minuman', 'name' => 'Teh Jahe dan Serai', 'slug' => 'teh-jahe-serai', 'description' => 'Seduhan jahe dan serai kering yang diracik oleh usaha rumahan.', 'price' => 42000, 'stock' => 20, 'weight_grams' => 150],
            ['seller' => 'seller.kopi@pasaraya.local', 'category' => 'hasil-pertanian', 'name' => 'Madu Hutan Cianjur', 'slug' => 'madu-hutan-cianjur', 'description' => 'Madu dari peternak lokal dalam botol 350 ml.', 'price' => 95000, 'stock' => 20, 'weight_grams' => 500],
            ['seller' => 'seller.kopi@pasaraya.local', 'category' => 'camilan', 'name' => 'Kacang Bawang Garut', 'slug' => 'kacang-bawang-garut', 'description' => 'Kacang tanah goreng berbumbu bawang, kemasan 250 gram.', 'price' => 32000, 'stock' => 20, 'weight_grams' => 300],
        ];
    }

    /**
     * @return array<string, array{address_line: string, district: string, city: string, province: string, postal_code: string, latitude: float, longitude: float, phone: string}>
     */
    private function addresses(): array
    {
        return [
            'buyer@pasaraya.local' => ['address_line' => 'Jl. Ciumbuleuit No. 21', 'district' => 'Cidadap', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40142', 'latitude' => -6.873200, 'longitude' => 107.603100, 'phone' => '081200000101'],
            'buyer2@pasaraya.local' => ['address_line' => 'Jl. Ahmad Yani No. 35', 'district' => 'Cibeunying Kidul', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40121', 'latitude' => -6.906100, 'longitude' => 107.642100, 'phone' => '081200000102'],
            'buyer3@pasaraya.local' => ['address_line' => 'Jl. Raya Lembang No. 8', 'district' => 'Lembang', 'city' => 'Bandung Barat', 'province' => 'Jawa Barat', 'postal_code' => '40391', 'latitude' => -6.811800, 'longitude' => 107.617400, 'phone' => '081200000103'],
            'buyer4@pasaraya.local' => ['address_line' => 'Jl. Dipatiukur No. 14', 'district' => 'Coblong', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40132', 'latitude' => -6.885600, 'longitude' => 107.615200, 'phone' => '081200000104'],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function favorites(): array
    {
        return [
            'buyer@pasaraya.local' => ['keripik-tempe-bandung', 'kopi-arabika-puntang'],
            'buyer2@pasaraya.local' => ['kain-batik-cap', 'tas-anyaman-bambu'],
            'buyer3@pasaraya.local' => ['sale-pisang-cijerah', 'madu-hutan-cianjur'],
            'buyer4@pasaraya.local' => ['sambal-roa-rumahan', 'teh-jahe-serai'],
        ];
    }
}
