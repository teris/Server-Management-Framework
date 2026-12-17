# Rust-SDK

Interaktive API-Referenz (alle Provider-Methoden, Klassen, Raw-`request`): [Swagger SDK](de/swagger-sdk.html) · Spec [`openapi-sdk-v1.yaml`](openapi-sdk-v1.yaml). Katalog: [`sdk/spec/operations.json`](../sdk/spec/operations.json).

Binde die Crate über den Pfad `sdk/rust` ein. Die Registry stellt mit `get(id)` Raw-HTTP und RPC bereit. Provider-spezifische Accessoren wie `docker()` oder `proxmox()` stellen zusätzlich Fachmethoden bereit.

```rust
use smf_sdk::ProviderRegistry;

#[tokio::main(flavor = "current_thread")]
async fn main() -> Result<(), Box<dyn std::error::Error>> {
    let registry = ProviderRegistry::from_file("config/providers.json")?;
    if let Some(provider) = registry.nextcloud() {
        println!("{:?}", provider.server_info(None).await);
        let status = provider.request("GET", "/status.php", None, None, None).await;
        println!("{}", status.data);
    }
    Ok(())
}
```

Im aufrufenden Projekt benötigt das Beispiel Tokio mit `macros` und `rt`. Für synchrone Programme bietet `BlockingRegistry` eine eigene Runtime. `run()` führt dort asynchrone Fachmethoden aus. Rufe die blockierende Schnittstelle aus einem synchronen Thread auf. Für Binärdaten im Request gibt es zusätzlich `request_bytes`. TLS verwendet Rustls. Der Unix-Socket-Transport ist auf Unix verfügbar. [Provider-Verträge](providers.md)
