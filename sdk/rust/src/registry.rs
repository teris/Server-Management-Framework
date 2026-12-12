use serde_json::Value;
use std::{collections::BTreeMap, future::Future, path::Path};

use crate::{providers, ConfigError, ConfigLoader, Headers, Parameters, Provider, Response};

pub struct ProviderRegistry {
    providers: BTreeMap<String, Provider>,
}

impl ProviderRegistry {
    pub fn from_file(path: impl AsRef<Path>) -> Result<Self, ConfigError> {
        Self::new(&ConfigLoader::read(path)?)
    }

    pub fn new(config: &Value) -> Result<Self, ConfigError> {
        let providers = ConfigLoader::enabled(config)?
            .into_iter()
            .map(|(id, entry)| Ok((id.clone(), Provider::new(id, entry)?)))
            .collect::<Result<_, ConfigError>>()?;
        Ok(Self { providers })
    }

    pub fn get(&self, id: &str) -> Option<&Provider> {
        self.providers.get(id)
    }

    pub fn all(&self) -> impl Iterator<Item = (&str, &Provider)> {
        self.providers
            .iter()
            .map(|(id, provider)| (id.as_str(), provider))
    }

    pub fn proxmox(&self) -> Option<providers::proxmox::Proxmox<'_>> {
        self.get("proxmox").map(providers::proxmox::Proxmox)
    }

    pub fn ispconfig(&self) -> Option<providers::ispconfig::ISPConfig3<'_>> {
        self.get("ispconfig").map(providers::ispconfig::ISPConfig3)
    }

    pub fn opengamepanel(&self) -> Option<providers::opengamepanel::OpenGamePanel<'_>> {
        self.get("opengamepanel")
            .map(providers::opengamepanel::OpenGamePanel)
    }

    pub fn ovh(&self) -> Option<providers::ovh::Ovh<'_>> {
        self.get("ovh").map(providers::ovh::Ovh)
    }

    pub fn opensearch(&self) -> Option<providers::opensearch::OpenSearch<'_>> {
        self.get("opensearch")
            .map(providers::opensearch::OpenSearch)
    }

    pub fn nextcloud(&self) -> Option<providers::nextcloud::Nextcloud<'_>> {
        self.get("nextcloud").map(providers::nextcloud::Nextcloud)
    }

    pub fn docker(&self) -> Option<providers::docker::Docker<'_>> {
        self.get("docker").map(providers::docker::Docker)
    }

    pub fn portainer(&self) -> Option<providers::portainer::Portainer<'_>> {
        self.get("portainer").map(providers::portainer::Portainer)
    }

    pub fn letsencrypt(&self) -> Option<providers::letsencrypt::LetsEncrypt<'_>> {
        self.get("letsencrypt")
            .map(providers::letsencrypt::LetsEncrypt)
    }
}

/// Runs the same async SDK on a private runtime for callers without Tokio.
pub struct BlockingRegistry {
    registry: ProviderRegistry,
    runtime: tokio::runtime::Runtime,
}

impl BlockingRegistry {
    pub fn from_file(path: impl AsRef<Path>) -> Result<Self, ConfigError> {
        Self::new(&ConfigLoader::read(path)?)
    }

    pub fn new(config: &Value) -> Result<Self, ConfigError> {
        let runtime = tokio::runtime::Builder::new_current_thread()
            .enable_all()
            .build()
            .map_err(|error| ConfigError(error.to_string()))?;
        let registry = runtime.block_on(async { ProviderRegistry::new(config) })?;
        Ok(Self { registry, runtime })
    }

    pub fn providers(&self) -> &ProviderRegistry {
        &self.registry
    }

    /// Drive a typed or raw operation from a synchronous thread.
    pub fn run<F: Future>(&self, future: F) -> F::Output {
        self.runtime.block_on(future)
    }

    pub fn request(
        &self,
        id: &str,
        method: &str,
        endpoint: &str,
        payload: Option<Value>,
        query: Option<&Parameters>,
        headers: Option<&Headers>,
    ) -> Response {
        match self.registry.get(id) {
            Some(provider) => self.run(provider.request(method, endpoint, payload, query, headers)),
            None => Response::failure("Provider is disabled or unknown"),
        }
    }

    pub fn rpc(&self, id: &str, operation: &str, parameters: Parameters) -> Response {
        match self.registry.get(id) {
            Some(provider) => self.run(provider.rpc(operation, parameters)),
            None => Response::failure("Provider is disabled or unknown"),
        }
    }
}
