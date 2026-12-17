use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct Ovh<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for Ovh<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl Ovh<'_> {
    pub async fn list_vps(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/vps", None, query, None).await
    }

    pub async fn get_vps(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/vps/{}", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn reboot_vps(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/vps/{}/reboot", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_vps_ips(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/vps/{}/ips", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_dedicated(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/dedicated/server", None, query, None)
            .await
    }

    pub async fn get_dedicated(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/dedicated/server/{}", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_dedicated_hardware(
        &self,
        service: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/dedicated/server/{}/specifications/hardware",
                    segment(service)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_dedicated_network(
        &self,
        service: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/dedicated/server/{}/specifications/network",
                    segment(service)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn reboot_dedicated(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/dedicated/server/{}/reboot", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_domains(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/domain", None, query, None).await
    }

    pub async fn get_domains(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/domain/{}", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_ips(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/ip", None, query, None).await
    }

    pub async fn get_ips(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/ip/{}", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn move_failover_ip(
        &self,
        ip: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/ip/{}/move", segment(ip)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn list_virtual_macs(&self, service: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/dedicated/server/{}/virtualMac", segment(service)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_virtual_mac(
        &self,
        service: &str,
        mac: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/dedicated/server/{}/virtualMac/{}",
                    segment(service),
                    segment(mac)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_virtual_mac_addresses(
        &self,
        service: &str,
        mac: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/dedicated/server/{}/virtualMac/{}/virtualAddress",
                    segment(service),
                    segment(mac)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_virtual_mac(
        &self,
        service: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/dedicated/server/{}/virtualMac", segment(service)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_virtual_mac(
        &self,
        service: &str,
        mac: &str,
        ip: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/dedicated/server/{}/virtualMac/{}/virtualAddress/{}",
                    segment(service),
                    segment(mac),
                    segment(ip)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_dns_zones(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/domain/zone", None, query, None)
            .await
    }

    pub async fn list_dns_records(&self, zone: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/domain/zone/{}/record", segment(zone)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_dns_records(
        &self,
        zone: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!("/domain/zone/{}/record/{}", segment(zone), segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_dns_records(
        &self,
        zone: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/domain/zone/{}/record", segment(zone)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_dns_records(
        &self,
        zone: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/domain/zone/{}/record/{}", segment(zone), segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_dns_records(
        &self,
        zone: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/domain/zone/{}/record/{}", segment(zone), segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn refresh_dns(&self, zone: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/domain/zone/{}/refresh", segment(zone)),
                None,
                query,
                None,
            )
            .await
    }
}
